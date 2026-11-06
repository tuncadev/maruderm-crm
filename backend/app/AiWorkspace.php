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
    private const SOURCE_ROOTS = ['app', 'backend/app', 'backend/routes', 'backend/config', 'backend/database/migrations',
        'backend/database/seeders', 'backend/tests', 'backend/lang', 'frontend/src', 'scripts', 'integrations/wordpress'];

    private const ROOT_FILES = ['README.md', 'AGENTS.md', 'package.json', 'backend/composer.json', 'frontend/package.json'];

    private const MAX_READ_BYTES = 200_000;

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
        ];
    }

    public function prompt(): string
    {
        return 'You can inspect approved source files of the Maruderm CRM (Laravel backend in backend/, Angular frontend in frontend/) with the provided tools. '
            .'Paths are relative to the project root. File changes must be implemented separately through Codex on an approved task branch. These tools cannot write files.';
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
                'write_file', 'edit_file' => throw new AiWorkspaceException('Read-only workspace. Use the approved Codex task branch workflow.'),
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
        if (! in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['php', 'ts', 'html', 'css', 'json', 'md', 'mjs'], true)) {
            throw new AiWorkspaceException('Only approved source text files can be read.');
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
        $command = ['rg', '--type-add=crm:*.{php,ts,html,css,json,md,mjs}', '--type=crm', '--line-number', '--no-heading', '--color=never', '--max-count=20', '--max-columns=300',
            '--glob=!.env*', '--glob=!.git', '--glob=!node_modules', '--glob=!vendor', '--glob=!dist', '--glob=!storage', '--glob=!bootstrap/cache', '--glob=!tmp', '--glob=!.agents',
            '--glob=!cache', '--glob=!logs', '--glob=!arch', '--glob=!artifacts', '--glob=!env.local', '--glob=!auth.json', '--glob=!*.key', '--glob=!*.pem', '--glob=!*.sqlite', '--glob=!*.sql'];
        if ($glob !== '') {
            $command[] = '--glob='.$glob;
            // Reapply exclusions after user filters: ripgrep's last matching glob wins.
            foreach (['.env*', '.*', '.git', 'storage', 'cache', 'logs', 'arch', 'artifacts', 'env.local', 'node_modules', 'vendor', 'dist', 'tmp', '.agents', 'auth.json', '*.key', '*.pem', '*.sqlite', '*.sql'] as $blocked) {
                $command[] = '--glob=!'.$blocked;
            }
        }
        $targets = [];
        foreach (self::SOURCE_ROOTS as $source) {
            try {
                $approved = $this->resolve($source);
                if (is_dir($approved) && ($target === $this->root || str_starts_with($approved, $target.'/') || $approved === $target)) {
                    $targets[] = $approved;
                }
            } catch (AiWorkspaceException) {
                // Missing or symlinked source roots are not searchable.
            }
        }
        if ($targets === [] && $target !== $this->root && ! array_any(self::SOURCE_ROOTS, fn (string $source): bool => str_starts_with($this->root.'/'.$source, $target.'/'))) {
            $targets = [$target];
        }
        if ($targets === []) {
            return 'No matches.';
        }
        $result = Process::path($this->root)->timeout(20)->run([...$command, '--', $pattern, ...$targets]);
        if (! in_array($result->exitCode(), [0, 1], true)) {
            throw new AiWorkspaceException('Source search is unavailable.');
        }
        $lines = array_slice(preg_split('/\R/', trim($result->output())) ?: [], 0, 200);
        $lines = array_map(fn (string $line) => Str::after($line, $this->root.'/'), $lines);

        return trim(implode("\n", $lines)) ?: 'No matches.';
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
        if (str_starts_with(implode('/', $segments), 'bootstrap/cache')) {
            throw new AiWorkspaceException('Runtime files are not available to AI tools.');
        }
        $relativePath = implode('/', $segments);
        $allowed = $relativePath === '' || in_array($relativePath, self::ROOT_FILES, true)
            || array_any(self::SOURCE_ROOTS, fn (string $source): bool => $relativePath === $source
                || str_starts_with($relativePath, $source.'/') || str_starts_with($source, $relativePath.'/'));
        if (! $allowed) {
            throw new AiWorkspaceException('Path is outside approved source folders.');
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
        if ($real !== false) {
            $resolved = substr($real, strlen($this->root) + 1);
            if ($resolved !== '' && ! in_array($resolved, self::ROOT_FILES, true)
                && ! array_any(self::SOURCE_ROOTS, fn (string $source): bool => $resolved === $source || str_starts_with($resolved, $source.'/') || str_starts_with($source, $resolved.'/'))) {
                throw new AiWorkspaceException('Resolved path is outside approved source folders.');
            }
            foreach (explode('/', $resolved) as $segment) {
                if ($this->secret($segment)) {
                    throw new AiWorkspaceException('Runtime and secret files are not available to AI tools.');
                }
            }
            if (str_starts_with($resolved, 'bootstrap/cache')) {
                throw new AiWorkspaceException('Runtime files are not available to AI tools.');
            }
        }
        if ($mustExist && ! file_exists($full)) {
            throw new AiWorkspaceException('Path not found.');
        }

        return $full;
    }

    private function secret(string $name): bool
    {
        return in_array($name, ['.git', 'storage', 'cache', 'logs', 'arch', 'artifacts', 'env.local', 'tmp', '.agents', 'node_modules', 'vendor', 'dist'], true) || (str_starts_with($name, '.') && $name !== '.env.example') || $name === 'auth.json' || (str_starts_with($name, '.env') && $name !== '.env.example')
            || str_ends_with($name, '.sql') || str_ends_with($name, '.sqlite') || str_ends_with($name, '.key') || str_ends_with($name, '.pem');
    }
}
