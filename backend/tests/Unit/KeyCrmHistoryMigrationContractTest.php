<?php

namespace Tests\Unit;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Fixtures\SyntheticHistoryReplay;

class KeyCrmHistoryMigrationContractTest extends TestCase
{
    public function test_resume_replay_and_isolated_restore_reconcile_a_full_synthetic_snapshot(): void
    {
        $fixture = require __DIR__.'/../Fixtures/keycrm-history-snapshot.php';
        $pages = $fixture['pages'];
        $manifest = array_map(SyntheticHistoryReplay::digest(...), $pages);
        $directory = sys_get_temp_dir().'/crm-history-'.bin2hex(random_bytes(10));
        mkdir($directory, 0700);

        try {
            $archive = $directory.'/archive.db';
            $first = new SyntheticHistoryReplay(new PDO('sqlite:'.$archive), $manifest);
            $first->recordPage(1, $pages[1]);
            $this->assertSame(2, $first->receipt($fixture['coverage'])['remaining_pages']);
            unset($first);

            $persisted = new PDO('sqlite:'.$archive);
            $resumed = new SyntheticHistoryReplay($persisted, $manifest);
            $resumed->recordPage(1, $pages[1]);
            try {
                $modifiedPage = $pages[1];
                $modifiedPage[0]['at'] = '2017-01-02T00:00:00Z';
                $resumed->recordPage(1, $modifiedPage);
                $this->fail('Changed replay must not replace the committed page.');
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('sealed snapshot manifest', $error->getMessage());
            }
            try {
                $resumed->recordPage(3, $pages[3]);
                $this->fail('An out-of-order page must not advance the checkpoint.');
            } catch (RuntimeException $error) {
                $this->assertStringContainsString('Page gap', $error->getMessage());
            }
            $resumed->recordPage(2, $pages[2]);
            $resumed->recordPage(3, $pages[3]);
            $resumed->recordPage(3, $pages[3]);

            $receipt = $resumed->receipt($fixture['coverage']);
            $this->assertSame(0, $receipt['remaining_pages']);
            $this->assertSame(0, $receipt['unexpected_pages']);
            $this->assertSame(0, $receipt['orphans']);
            $this->assertSame(0, $receipt['invalid_files']);
            $this->assertSame(0, $receipt['page_digest_mismatches']);
            $this->assertSame([
                'attachment' => 1, 'audit_event' => 1, 'contact' => 2, 'custom_field' => 1,
                'note' => 1, 'order' => 2, 'payment' => 2, 'receipt' => 1, 'refund' => 1,
                'shipment' => 1, 'sku' => 1, 'tag' => 1,
            ], $receipt['counts']);
            $this->assertSame('2017-02-04T00:00:00Z', $receipt['oldest_order_at']);
            $this->assertSame(1, $receipt['period_counts']['2017|alpha|KeyCRM|order']);
            $this->assertSame(1, $receipt['period_counts']['2018|alpha|PaymentFixture|refund']);
            $this->assertSame(1, $receipt['period_counts']['2024|beta|KeyCRM|order']);
            $this->assertSame([
                'alpha|FiscalFixture|receipt|UAH' => 40000, 'alpha|KeyCRM|order|UAH' => 40000,
                'alpha|PaymentFixture|payment|UAH' => 40000, 'alpha|PaymentFixture|refund|UAH' => -3500,
                'beta|KeyCRM|order|EUR' => 12345, 'beta|PaymentFixture|payment|EUR' => 12345,
            ], $receipt['money_minor']);
            $this->assertSame([$fixture['digest'] => 1], $receipt['file_digests']);
            $this->assertSame(array_keys($fixture['coverage']), $receipt['coverage_gaps']);
            $this->assertFalse($receipt['eligible_under_fixture_contract']);
            $this->assertTrue($resumed->receipt(array_fill_keys(array_keys($fixture['coverage']), 'verified'))['eligible_under_fixture_contract']);
            $safeReport = json_encode($receipt, JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('Person Fixture', $safeReport);
            $this->assertStringNotContainsString('Internal fixture note', $safeReport);
            $this->assertStringNotContainsString($pages[2][2]['file']['bytes'], $safeReport);

            $restoredPath = $directory.'/restore.db';
            $persisted->exec('VACUUM INTO '.$persisted->quote($restoredPath));
            $restoredDb = new PDO('sqlite:'.$restoredPath);
            $restored = new SyntheticHistoryReplay($restoredDb, $manifest);
            $this->assertSame($receipt, $restored->receipt($fixture['coverage']));
            $this->assertSame([
                'order', 'payment', 'shipment', 'receipt', 'attachment', 'note', 'tag', 'custom_field', 'audit_event', 'refund',
            ], array_column($restored->orderTimeline('alpha', '7'), 'family'));
            $this->assertSame(['order', 'payment'], array_column($restored->orderTimeline('beta', '7'), 'family'));
            $this->assertSame('7', $restored->orderTimeline('alpha', '7')[0]['id']);

            $restoredDb->exec("UPDATE fixture_records SET body=replace(body,'Internal fixture note','modified fixture note') WHERE family='note'");
            $tampered = $restored->receipt($fixture['coverage']);
            $this->assertSame(1, $tampered['page_digest_mismatches']);
            $this->assertFalse($tampered['eligible_under_fixture_contract']);
            $this->assertSame(0, $resumed->receipt($fixture['coverage'])['page_digest_mismatches']);
        } finally {
            unset($first, $restored, $restoredDb, $resumed, $persisted);
            @unlink($directory.'/archive.db');
            @unlink($directory.'/restore.db');
            rmdir($directory);
        }
    }

    public function test_bad_attachment_rolls_back_the_whole_page_and_does_not_advance_cursor(): void
    {
        $fixture = require __DIR__.'/../Fixtures/keycrm-history-snapshot.php';
        $pages = $fixture['pages'];
        $pages[2][2]['file']['bytes'] = base64_encode('damaged');
        $restore = new SyntheticHistoryReplay(new PDO('sqlite::memory:'), array_map(SyntheticHistoryReplay::digest(...), $pages));
        $restore->recordPage(1, $pages[1]);
        try {
            $restore->recordPage(2, $pages[2]);
            $this->fail('A bad attachment must reject the entire page.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Attachment digest', $error->getMessage());
        }
        $receipt = $restore->receipt($fixture['coverage']);
        $this->assertSame(2, $receipt['remaining_pages']);
        $this->assertArrayNotHasKey('receipt', $receipt['counts']);
        $this->assertArrayNotHasKey('refund', $receipt['counts']);
    }

    public function test_missing_account_local_relation_is_not_filled_from_another_account(): void
    {
        $fixture = require __DIR__.'/../Fixtures/keycrm-history-snapshot.php';
        $pages = $fixture['pages'];
        array_shift($pages[3]);
        $restore = new SyntheticHistoryReplay(new PDO('sqlite::memory:'), array_map(SyntheticHistoryReplay::digest(...), $pages));
        foreach ($pages as $number => $page) {
            $restore->recordPage($number, $page);
        }
        $receipt = $restore->receipt([]);
        $this->assertSame(1, $receipt['orphans']);
        $this->assertFalse($receipt['eligible_under_fixture_contract']);
    }
}
