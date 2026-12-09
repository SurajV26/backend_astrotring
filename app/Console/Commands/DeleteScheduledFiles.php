<?php

namespace App\Console\Commands;

use DateTimeImmutable;
use FilesystemIterator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use UnexpectedValueException;

class DeleteScheduledFiles extends Command
{
    protected $signature = 'app:delete-scheduled-files';
    protected $description = 'Delete files and directories once their scheduled date arrives';

    public function handle(): int
    {
        $configPath = base_path('delete_schedule.json');
        if (!file_exists($configPath)) {
            $this->info('No schedule file found.');
            return self::SUCCESS;
        }

        $contents = @file_get_contents($configPath);
        $config = $contents === false ? null : json_decode($contents, true);
        if (!is_array($config) || !is_string($config['delete_at'] ?? null)
            || !is_array($config['files'] ?? null) || !array_is_list($config['files'])) {
            $this->error('Invalid schedule. Set delete_at and provide a files array.');
            return self::FAILURE;
        }

        if (array_key_exists('enabled', $config) && !is_bool($config['enabled'])) {
            $this->error('Invalid enabled value. Use true or false.');
            return self::FAILURE;
        }

        if (($config['enabled'] ?? true) === false) {
            $this->info('Scheduled deletion is paused.');
            return self::SUCCESS;
        }

        $now = now();
        $format = 'Y-m-d H:i:s';
        $date = $config['delete_at'];
        $deleteAt = str_contains($date, "\0")
            ? false
            : DateTimeImmutable::createFromFormat($format, $date, $now->getTimezone());
        if ($deleteAt === false || $deleteAt->format($format) !== $date) {
            $this->error('Invalid delete_at. Use YYYY-MM-DD HH:MM:SS.');
            return self::FAILURE;
        }

        if ($now->lt($deleteAt)) {
            $this->info('Not time yet.');
            return self::SUCCESS;
        }

        $base = realpath(base_path());
        if ($base === false) {
            $this->error('Could not resolve the project directory.');
            return self::FAILURE;
        }

        $failed = false;
        foreach ($config['files'] as $entry) {
            $relative = is_string($entry) ? rtrim(str_replace('\\', '/', $entry), '/') : '';
            if ($relative === '' || str_starts_with($relative, '/')
                || str_contains($relative, ':') || str_contains($relative, "\0")
                || array_intersect(explode('/', $relative), ['', '.', '..'])) {
                $this->error('Invalid path. Use a file or directory path relative to the project.');
                $failed = true;
                continue;
            }

            $path = $base.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (!file_exists($path) && !is_link($path)) {
                $this->info("Not found: $entry");
                continue;
            }

            try {
                $deleted = $this->deletePath($path);
            } catch (UnexpectedValueException) {
                $deleted = false;
            }

            if ($deleted) {
                $this->info("Deleted: $entry");
                continue;
            }

            $this->error("Could not delete: $entry");
            $failed = true;
        }

        if ($failed) {
            return self::FAILURE;
        }

        if (!File::delete($configPath)) {
            $this->error('Could not remove the schedule file.');
            return self::FAILURE;
        }

        $this->info('Schedule file removed.');
        return self::SUCCESS;
    }

    private function deletePath(string $path): bool
    {
        $resolved = realpath($path);
        // A different resolved path can point through a symlink or junction.
        $samePath = $resolved !== false && (DIRECTORY_SEPARATOR === '\\'
            ? strcasecmp($path, $resolved) === 0
            : $path === $resolved);
        if (!$samePath || is_link($path)) {
            return false;
        }

        if (!is_dir($path)) {
            return File::delete($path);
        }

        $items = new FilesystemIterator($path);
        foreach ($items as $item) {
            if (!$this->deletePath($item->getPathname())) {
                return false;
            }
        }
        unset($items);

        return @rmdir($path);
    }
}
