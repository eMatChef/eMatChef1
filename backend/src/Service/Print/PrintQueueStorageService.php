<?php

declare(strict_types=1);

namespace App\Service\Print;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** PDF-Dateien für Druckaufträge unter var/uploads/print-queue/{jobId}.pdf */
final class PrintQueueStorageService
{
    private string $directory;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        string $projectDir,
    ) {
        $this->directory = $projectDir . '/var/uploads/print-queue';
    }

    public function store(string $jobId, string $pdfBytes): string
    {
        if (!preg_match('/^[a-z0-9]{20,25}$/', $jobId)) {
            throw new \InvalidArgumentException('Ungültige Job-ID');
        }
        if ($pdfBytes === '') {
            throw new \InvalidArgumentException('Leeres PDF');
        }
        if (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Druckwarteschlange konnte nicht angelegt werden');
        }
        $relative = 'print-queue/' . $jobId . '.pdf';
        $path = $this->directory . '/' . $jobId . '.pdf';
        if (file_put_contents($path, $pdfBytes) === false) {
            throw new \RuntimeException('PDF konnte nicht gespeichert werden');
        }

        return $relative;
    }

    public function absolutePath(string $relativePath): string
    {
        if (!str_starts_with($relativePath, 'print-queue/') || str_contains($relativePath, '..')) {
            throw new \InvalidArgumentException('Ungültiger PDF-Pfad');
        }

        return dirname($this->directory) . '/' . $relativePath;
    }

    public function delete(string $relativePath): void
    {
        $path = $this->absolutePath($relativePath);
        if (is_file($path)) {
            unlink($path);
        }
    }

    public function read(string $relativePath): string
    {
        $path = $this->absolutePath($relativePath);
        $bytes = @file_get_contents($path);

        return \is_string($bytes) ? $bytes : '';
    }
}
