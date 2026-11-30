<?php

namespace Tests\Fixtures;

use PDO;
use RuntimeException;
use Throwable;

/** Test-only reference contract. No vendor connector, production database or outgoing effects. */
final class SyntheticHistoryReplay
{
    /** @param array<string, string> $pageDigests */
    public function __construct(private PDO $archive, private array $pageDigests)
    {
        if ($archive->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            throw new RuntimeException('Fixture requires an isolated SQLite archive.');
        }
        $archive->exec('CREATE TABLE IF NOT EXISTS fixture_pages (page INTEGER PRIMARY KEY, digest TEXT NOT NULL)');
        $archive->exec('CREATE TABLE IF NOT EXISTS fixture_records (
            account TEXT NOT NULL, family TEXT NOT NULL, external_id TEXT NOT NULL, body TEXT NOT NULL,
            page INTEGER NOT NULL, position INTEGER NOT NULL, UNIQUE(page, position),
            PRIMARY KEY(account, family, external_id)
        )');
    }

    public static function digest(array $records): string
    {
        return hash('sha256', json_encode($records, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    public function recordPage(int $page, array $records): void
    {
        $digest = self::digest($records);
        if (($this->pageDigests[$page] ?? null) !== $digest) {
            throw new RuntimeException('Page does not match the sealed snapshot manifest.');
        }
        $known = $this->archive->prepare('SELECT digest FROM fixture_pages WHERE page=?');
        $known->execute([$page]);
        $persisted = $known->fetchColumn();
        if ($persisted === $digest) {
            return;
        }
        if ($page !== ((int) $this->archive->query('SELECT COALESCE(MAX(page),0) FROM fixture_pages')->fetchColumn()) + 1) {
            throw new RuntimeException('Page gap in the sealed snapshot.');
        }

        $this->archive->beginTransaction();
        try {
            $record = $this->archive->prepare('INSERT INTO fixture_records VALUES (?,?,?,?,?,?)');
            foreach ($records as $position => $row) {
                if (isset($row['file'])) {
                    $bytes = base64_decode($row['file']['bytes'], true);
                    if ($bytes === false || hash('sha256', $bytes) !== $row['file']['sha256']) {
                        throw new RuntimeException('Attachment digest does not match source bytes.');
                    }
                }
                // Identical page retries are safe above; repeating identities on different pages is not coverage proof.
                $record->execute([$row['account'], $row['family'], $row['id'], json_encode($row, JSON_THROW_ON_ERROR), $page, $position]);
            }
            $checkpoint = $this->archive->prepare('INSERT INTO fixture_pages VALUES (?,?)');
            $checkpoint->execute([$page, $digest]);
            $this->archive->commit();
        } catch (Throwable $error) {
            $this->archive->rollBack();

            throw $error;
        }
    }

    /** @param array<string, string> $capabilities Family => verified source status for this fixture. */
    public function receipt(array $capabilities): array
    {
        $pageProofs = $this->archive->query('SELECT page,digest FROM fixture_pages ORDER BY page')->fetchAll(PDO::FETCH_KEY_PAIR);
        $pageProofs = array_map('strval', $pageProofs);
        $pageGaps = count(array_diff_assoc($this->pageDigests, $pageProofs));
        $unexpectedPages = count(array_diff_key($pageProofs, $this->pageDigests));
        $rows = $this->archive->query('SELECT * FROM fixture_records ORDER BY page,position')->fetchAll(PDO::FETCH_ASSOC);
        $materialized = [];
        foreach ($rows as $row) {
            $materialized[$row['page']][] = json_decode($row['body'], true, 512, JSON_THROW_ON_ERROR);
        }
        $digestMismatches = 0;
        foreach ($pageProofs as $page => $recorded) {
            $digestMismatches += self::digest($materialized[$page] ?? []) === $recorded ? 0 : 1;
        }
        $digestMismatches += count(array_diff_key($materialized, $pageProofs));
        $known = [];
        foreach ($rows as $row) {
            $known[$row['account']][$row['family']][$row['external_id']] = true;
        }

        $families = $periods = $amounts = $fileDigests = [];
        $orphans = $invalidFiles = 0;
        $oldest = null;
        foreach ($rows as $r) {
            $row = json_decode($r['body'], true, 512, JSON_THROW_ON_ERROR);
            if ([$row['account'], $row['family'], $row['id']] !== [$r['account'], $r['family'], $r['external_id']]) {
                throw new RuntimeException('Record body does not match its stored identity.');
            }
            $family = $row['family'];
            $period = substr($row['at'], 0, 4).'|'.$row['account'].'|'.$row['provider'].'|'.$family;
            $families[$family] = ($families[$family] ?? 0) + 1;
            $periods[$period] = ($periods[$period] ?? 0) + 1;
            if ($family === 'order' && ($oldest === null || $row['at'] < $oldest)) {
                $oldest = $row['at'];
            }
            foreach ($row['links'] as [$parentFamily, $parentId]) {
                $orphans += isset($known[$row['account']][$parentFamily][$parentId]) ? 0 : 1;
            }
            if (isset($row['money'])) {
                $money = $row['money'];
                if (! is_int($money['minor']) || ! preg_match('/\A[A-Z]{3}\z/', $money['currency'])) {
                    throw new RuntimeException('Source amounts require integer minor units and original currency.');
                }
                $key = $row['account'].'|'.$row['provider'].'|'.$family.'|'.$money['currency'];
                $sum = ($amounts[$key] ?? 0) + $money['minor'];
                if (! is_int($sum)) {
                    throw new RuntimeException('Minor-unit sum overflow.');
                }
                $amounts[$key] = $sum;
            }
            if (isset($row['file'])) {
                $bytes = base64_decode($row['file']['bytes'], true);
                $digest = $bytes === false ? null : hash('sha256', $bytes);
                $invalidFiles += ($digest === null || $digest !== $row['file']['sha256']) ? 1 : 0;
                if ($digest !== null) {
                    $fileDigests[$digest] = ($fileDigests[$digest] ?? 0) + 1;
                }
            }
        }

        $gaps = array_keys(array_filter($capabilities, static fn (string $value): bool => $value !== 'verified'));
        ksort($families);
        ksort($periods);
        ksort($amounts);
        ksort($fileDigests);

        return [
            'remaining_pages' => $pageGaps, 'unexpected_pages' => $unexpectedPages, 'counts' => $families, 'period_counts' => $periods,
            'oldest_order_at' => $oldest, 'money_minor' => $amounts, 'file_digests' => $fileDigests,
            'orphans' => $orphans, 'invalid_files' => $invalidFiles, 'page_digest_mismatches' => $digestMismatches, 'coverage_gaps' => $gaps,
            'eligible_under_fixture_contract' => $pageGaps === 0 && $unexpectedPages === 0 && $orphans === 0 && $invalidFiles === 0 && $digestMismatches === 0 && $gaps === [],
        ];
    }

    public function orderTimeline(string $account, string $id): array
    {
        $wanted = $this->archive->prepare('SELECT body FROM fixture_records WHERE account=? ORDER BY family,external_id');
        $wanted->execute([$account]);
        $matches = [];
        foreach ($wanted->fetchAll(PDO::FETCH_COLUMN) as $body) {
            $row = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            if ([$row['family'], $row['id']] === ['order', $id] || in_array(['order', $id], $row['links'], true)) {
                $matches[] = $row;
            }
        }
        usort($matches, static fn (array $a, array $b): int => [$a['at'], $a['family'], $a['id']] <=> [$b['at'], $b['family'], $b['id']]);

        return $matches;
    }
}
