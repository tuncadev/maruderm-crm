<?php

namespace App;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * File tools the chat agents can call, confined to one project folder (owner request 2026-10-30).
 * Paths never leave the root, and secrets (.env files, Git internals) stay out of reach.
 */
class AiWorkspace
{
    private const MAX_READ_BYTES = 200_000;

    private const MAX_WRITE_BYTES = 1_000_000;

    private function __construct(public readonly string $root) {}

    /** Null unless file tools are switched on for this environment and the root exists. */
    public static function fromConfig(): ?self
    {
        $root = config('services.ai_workspace.root');
        $real = is_string($root) && $root !== '' ? realpath($root) : false;

        return config('services.ai_workspace.enabled') && $real !== false && is_dir($real) ? new self($real) : null;
    }

    /** @return list<array{name: string, description: string, schema: array<string, mixed>}> */
    public function definitions(): array
    {
        $path = ['type' => 'string', 'description' => 'Path relative to the project root, for example backend/app/User.php. Use "." for the root.'];

        return [
            ['name' => 'list_directory', 'description' => 'List files and folders in a project directory. Folders end with a slash.',
                'schema' => ['type' => 'object', 'properties' => ['path' => $path], 'required' => ['path']]],
            ['name' => 'read_file', 'description' => 'Read a text file with line numbers. Optionally limit to a line range.',
                'schema' => ['type' => 'object', 'properties' => ['path' => $path,
                    'start_line' => ['type' => 'integer', 'description' => 'First line, 1-based.'],
                    'end_line' => ['type' => 'integer', 'description' => 'Last line, inclusive.']], 'required' => ['path']]],
            ['name' => 'search', 'description' => 'Search file contents with a regular expression (ripgrep syntax). Returns matching lines as path:line:text.',
                'schema' => ['type' => 'object', 'properties' => ['pattern' => ['type' => 'string'], 'path' => $path,
                    'glob' => ['type' => 'string', 'description' => 'Optional file filter, for example *.php.']], 'required' => ['pattern']]],
            ['name' => 'write_file', 'description' => 'Create a file or replace its entire content. Parent folders are created as needed.',
                'schema' => ['type' => 'object', 'properties' => ['path' => $path, 'content' => ['type' => 'string']], 'required' => ['path', 'content']]],
            ['name' => 'edit_file', 'description' => 'Replace one exact, unique piece of text in a file. Read the file first; old_text must match exactly once, including whitespace.',
                'schema' => ['type' => 'object', 'properties' => ['path' => $path, 'old_text' => ['type' => 'string'], 'new_text' => ['type' => 'string']],
                    'required' => ['path', 'old_text', 'new_text']]],
        ];
    }

    public function prompt(): string
    {
        return 'You can inspect and change the project files of the Maruderm CRM (Laravel backend in backend/, Angular frontend in frontend/) with the provided tools. '
            .'Paths are relative to the project root. Read files before editing them, keep changes focused, and tell the user which files you changed.';
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, output: string, path: string, changed: bool}
     */
    public function run(string $tool, array $input): array
    {
        $path = is_string($input['path'] ?? null) ? $input['path'] : '.';
        try {
            return match ($tool) {
                'list_directory' => $this->ok($path, $this->listDirectory($path)),
                'read_file' => $this->ok($path, $this->readFile($path, (int) ($input['start_line'] ?? 1), (int) ($input['end_line'] ?? 0))),
                'search' => $this->ok($path, $this->search((string) ($input['pattern'] ?? ''), $path, (string) ($input['glob'] ?? ''))),
                'write_file' => $this->ok($path, $this->writeFile($path, (string) ($input['content'] ?? '')), true),
                'edit_file' => $this->ok($path, $this->editFile($path, (string) ($input['old_text'] ?? ''), (string) ($input['new_text'] ?? '')), true),
                default => throw new AiWorkspaceException('Unknown tool.'),
            };
        } catch (AiWorkspaceException $exception) {
            return ['ok' => false, 'output' => 'Error: '.$exception->getMessage(), 'path' => $path, 'changed' => false];
        }
    }

    /** @return array{ok: bool, output: string, path: string, changed: bool} */
    private function ok(string $path, string $output, bool $changed = false): array
    {
        return ['ok' => true, 'output' => $output, 'path' => $path, 'changed' => $changed];
    }

    private function listDirectory(string $path): string
    {
        $directory = $this->resolve($path);
        if (! is_dir($directory)) {
            throw new AiWorkspaceException('Not a directory.');
        }
        $entries = [];
        foreach (scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..' || $this->secret($name)) {
                continue;
            }
            $entries[] = is_dir($directory.'/'.$name) ? $name.'/' : $name;
        }

        return implode("\n", array_slice($entries, 0, 500)) ?: '(empty)';
    }

    private function readFile(string $path, int $start, int $end): string
    {
        $file = $this->resolve($path);
        if (! is_file($file)) {
            throw new AiWorkspaceException('File not found.');
        }
        if (filesize($file) > self::MAX_READ_BYTES * 5) {
            throw new AiWorkspaceException('File is too large to read.');
        }
        $lines = preg_split('/\R/', (string) file_get_contents($file)) ?: [];
        $start = max(1, $start);
        $end = $end > 0 ? min($end, count($lines)) : count($lines);
        $output = '';
        for ($line = $start; $line <= $end; $line++) {
            $output .= $line."\t".$lines[$line - 1]."\n";
            if (strlen($output) > self::MAX_READ_BYTES) {
                return $output."… (truncated at line {$line}; read further with start_line)";
            }
        }

        return $output === '' ? '(empty file)' : $output;
    }

    private function search(string $pattern, string $path, string $glob): string
    {
        if ($pattern === '') {
            throw new AiWorkspaceException('Pattern is required.');
        }
        $target = $this->resolve($path);
        $command = ['rg', '--line-number', '--no-heading', '--color=never', '--max-count=20', '--max-columns=300',
            '--glob=!.env*', '--glob=!.git', '--glob=!node_modules', '--glob=!vendor', '--glob=!dist'];
        if ($glob !== '') {
            $command[] = '--glob='.$glob;
        }
        $result = Process::path($this->root)->timeout(20)->run([...$command, '--', $pattern, $target]);
        $lines = array_slice(preg_split('/\R/', trim($result->output())) ?: [], 0, 200);
        $lines = array_map(fn (string $line) => Str::after($line, $this->root.'/'), $lines);

        return trim(implode("\n", $lines)) ?: 'No matches.';
    }

    private function writeFile(string $path, string $content): string
    {
        if (strlen($content) > self::MAX_WRITE_BYTES) {
            throw new AiWorkspaceException('Content is larger than 1 MB.');
        }
        $file = $this->resolve($path, mustExist: false);
        if (is_dir($file)) {
            throw new AiWorkspaceException('Path is a directory.');
        }
        $existed = is_file($file);
        if (! is_dir(dirname($file)) && ! mkdir(dirname($file), 0775, true)) {
            throw new AiWorkspaceException('Could not create the folder.');
        }
        if (file_put_contents($file, $content) === false) {
            throw new AiWorkspaceException('Could not write the file.');
        }

        return ($existed ? 'Replaced ' : 'Created ').$path.' ('.strlen($content).' bytes).';
    }

    private function editFile(string $path, string $old, string $new): string
    {
        $file = $this->resolve($path);
        if (! is_file($file)) {
            throw new AiWorkspaceException('File not found.');
        }
        if ($old === '') {
            throw new AiWorkspaceException('old_text is required.');
        }
        $content = (string) file_get_contents($file);
        $count = substr_count($content, $old);
        if ($count !== 1) {
            throw new AiWorkspaceException($count === 0 ? 'old_text was not found.' : "old_text matches {$count} times; include more context.");
        }
        if (file_put_contents($file, str_replace($old, $new, $content)) === false) {
            throw new AiWorkspaceException('Could not write the file.');
        }

        return 'Edited '.$path.'.';
    }

    /** Resolves a project-relative path, refusing anything outside the root or holding secrets. */
    private function resolve(string $path, bool $mustExist = true): string
    {
        $relative = trim(str_replace('\\', '/', $path), '/');
        $segments = [];
        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                throw new AiWorkspaceException('Paths cannot go above the project root.');
            }
            if ($this->secret($segment)) {
                throw new AiWorkspaceException('This path is not available to AI tools.');
            }
            $segments[] = $segment;
        }
        $full = $this->root.($segments ? '/'.implode('/', $segments) : '');
        // Symlinks must not lead outside the root: check the deepest existing ancestor.
        $existing = $full;
        while (! file_exists($existing) && $existing !== $this->root) {
            $existing = dirname($existing);
        }
        $real = realpath($existing);
        if ($real === false || ($real !== $this->root && ! str_starts_with($real, $this->root.'/'))) {
            throw new AiWorkspaceException('Paths cannot leave the project root.');
        }
        if ($mustExist && ! file_exists($full)) {
            throw new AiWorkspaceException('Path not found.');
        }

        return $full;
    }

    private function secret(string $name): bool
    {
        return $name === '.git' || $name === 'auth.json' || (str_starts_with($name, '.env') && $name !== '.env.example')
            || str_ends_with($name, '.key') || str_ends_with($name, '.pem');
    }
}
