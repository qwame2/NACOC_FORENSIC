<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Server-side file compression service (second line of defense after browser-side SmartCompressor).
 * Uses Imagick / GD for images, Ghostscript (when available) for PDFs, and ZipArchive for bundling.
 */
class FileCompressionService
{
    private const MAX_IMAGE_DIMENSION = 1920;
    private const JPEG_QUALITY = 82;

    /**
     * Compress a file already stored on a Laravel Storage disk in-place if a smaller version is produced.
     *
     * @return array{compressed: bool, original_bytes: int, final_bytes: int, method: string|null}
     */
    public function compressDiskFile(string $disk, string $relativePath): array
    {
        try {
            $storage = Storage::disk($disk);
            if (!$storage->exists($relativePath)) {
                return ['compressed' => false, 'original_bytes' => 0, 'final_bytes' => 0, 'method' => null];
            }

            $absolutePath = $storage->path($relativePath);
            return $this->compressFileAtPath($absolutePath);
        } catch (\Throwable $e) {
            Log::warning('FileCompressionService::compressDiskFile failed: ' . $e->getMessage());
            return ['compressed' => false, 'original_bytes' => 0, 'final_bytes' => 0, 'method' => null];
        }
    }

    /**
     * Compress an image or PDF file in-place at the given filesystem path.
     *
     * @return array{compressed: bool, original_bytes: int, final_bytes: int, method: string|null}
     */
    public function compressFileAtPath(string $absolutePath): array
    {
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            return ['compressed' => false, 'original_bytes' => 0, 'final_bytes' => 0, 'method' => null];
        }

        $originalBytes = (int) filesize($absolutePath);
        if ($originalBytes <= 0) {
            return ['compressed' => false, 'original_bytes' => 0, 'final_bytes' => 0, 'method' => null];
        }

        $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));

        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return $this->compressImage($absolutePath, $ext, $originalBytes);
        }

        if ($ext === 'pdf') {
            return $this->compressPdf($absolutePath, $originalBytes);
        }

        return ['compressed' => false, 'original_bytes' => $originalBytes, 'final_bytes' => $originalBytes, 'method' => null];
    }

    /**
     * Bundle multiple files into a single ZIP archive using PHP's ZipArchive.
     */
    public function createZipArchive(array $absoluteFilePaths, string $destinationZipPath): bool
    {
        if (!class_exists(\ZipArchive::class)) {
            return false;
        }

        $zip = new \ZipArchive();
        if ($zip->open($destinationZipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return false;
        }

        foreach ($absoluteFilePaths as $entryName => $filePath) {
            if (!is_file($filePath) || !is_readable($filePath)) {
                continue;
            }
            $localName = is_string($entryName) ? $entryName : basename($filePath);
            $zip->addFile($filePath, $localName);
        }

        return $zip->close();
    }

    private function compressImage(string $path, string $ext, int $originalBytes): array
    {
        if ($originalBytes < 250 * 1024) {
            return ['compressed' => false, 'original_bytes' => $originalBytes, 'final_bytes' => $originalBytes, 'method' => null];
        }

        if (extension_loaded('imagick')) {
            try {
                $img = new \Imagick($path);
                $img->autoOrient();
                $w = $img->getImageWidth();
                $h = $img->getImageHeight();

                if ($w > self::MAX_IMAGE_DIMENSION || $h > self::MAX_IMAGE_DIMENSION) {
                    $img->resizeImage(self::MAX_IMAGE_DIMENSION, self::MAX_IMAGE_DIMENSION, \Imagick::FILTER_LANCZOS, 1, true);
                }

                $img->stripImage();
                $img->setImageCompressionQuality(self::JPEG_QUALITY);

                $tmpPath = $path . '.tmp.' . $ext;
                $img->writeImage($tmpPath);
                $img->destroy();

                return $this->replaceIfSmaller($path, $tmpPath, $originalBytes, 'imagick');
            } catch (\Throwable $e) {
                Log::warning('Imagick compression failed: ' . $e->getMessage());
            }
        }

        if (extension_loaded('gd')) {
            return $this->compressImageWithGd($path, $ext, $originalBytes);
        }

        return ['compressed' => false, 'original_bytes' => $originalBytes, 'final_bytes' => $originalBytes, 'method' => null];
    }

    private function compressImageWithGd(string $path, string $ext, int $originalBytes): array
    {
        $src = match ($ext) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($path),
            'png' => @imagecreatefrompng($path),
            'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };

        if (!$src) {
            return ['compressed' => false, 'original_bytes' => $originalBytes, 'final_bytes' => $originalBytes, 'method' => null];
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $target = $src;

        if ($w > self::MAX_IMAGE_DIMENSION || $h > self::MAX_IMAGE_DIMENSION) {
            $ratio = min(self::MAX_IMAGE_DIMENSION / $w, self::MAX_IMAGE_DIMENSION / $h);
            $newW = max(1, (int) round($w * $ratio));
            $newH = max(1, (int) round($h * $ratio));
            $resized = imagecreatetruecolor($newW, $newH);
            if ($ext === 'png' || $ext === 'webp') {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
            }
            imagecopyresampled($resized, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
            imagedestroy($src);
            $target = $resized;
        }

        $tmpPath = $path . '.tmp.' . $ext;
        $saved = match ($ext) {
            'jpg', 'jpeg' => imagejpeg($target, $tmpPath, self::JPEG_QUALITY),
            'png' => imagepng($target, $tmpPath, 7),
            'webp' => function_exists('imagewebp') ? imagewebp($target, $tmpPath, self::JPEG_QUALITY) : false,
            default => false,
        };
        imagedestroy($target);

        if (!$saved) {
            @unlink($tmpPath);
            return ['compressed' => false, 'original_bytes' => $originalBytes, 'final_bytes' => $originalBytes, 'method' => null];
        }

        return $this->replaceIfSmaller($path, $tmpPath, $originalBytes, 'gd');
    }

    private function compressPdf(string $path, int $originalBytes): array
    {
        if ($originalBytes < 512 * 1024 || !function_exists('proc_open')) {
            return ['compressed' => false, 'original_bytes' => $originalBytes, 'final_bytes' => $originalBytes, 'method' => null];
        }

        $gsBinary = $this->findGhostscriptBinary();
        if (!$gsBinary) {
            return ['compressed' => false, 'original_bytes' => $originalBytes, 'final_bytes' => $originalBytes, 'method' => null];
        }

        $tmpPath = $path . '.tmp.pdf';
        $cmd = [
            $gsBinary,
            '-sDEVICE=pdfwrite',
            '-dCompatibilityLevel=1.4',
            '-dPDFSETTINGS=/ebook',
            '-dNOPAUSE',
            '-dQUIET',
            '-dBATCH',
            '-sOutputFile=' . $tmpPath,
            $path,
        ];

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = @proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($process)) {
            return ['compressed' => false, 'original_bytes' => $originalBytes, 'final_bytes' => $originalBytes, 'method' => null];
        }

        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0 || !is_file($tmpPath)) {
            @unlink($tmpPath);
            return ['compressed' => false, 'original_bytes' => $originalBytes, 'final_bytes' => $originalBytes, 'method' => null];
        }

        // Verify valid PDF header before replacing original
        $header = @file_get_contents($tmpPath, false, null, 0, 5);
        if ($header !== '%PDF-') {
            @unlink($tmpPath);
            return ['compressed' => false, 'original_bytes' => $originalBytes, 'final_bytes' => $originalBytes, 'method' => null];
        }

        return $this->replaceIfSmaller($path, $tmpPath, $originalBytes, 'ghostscript');
    }

    private function findGhostscriptBinary(): ?string
    {
        $candidates = PHP_OS_FAMILY === 'Windows'
            ? ['gswin64c', 'gswin32c', 'gs']
            : ['gs'];

        foreach ($candidates as $bin) {
            $checkCmd = PHP_OS_FAMILY === 'Windows' ? "where {$bin} 2>NUL" : "command -v {$bin} 2>/dev/null";
            $out = @shell_exec($checkCmd);
            if (is_string($out) && trim($out) !== '') {
                return trim(strtok($out, "\r\n"));
            }
        }

        return null;
    }

    private function replaceIfSmaller(string $originalPath, string $tmpPath, int $originalBytes, string $method): array
    {
        if (!is_file($tmpPath)) {
            return ['compressed' => false, 'original_bytes' => $originalBytes, 'final_bytes' => $originalBytes, 'method' => null];
        }

        $newBytes = (int) filesize($tmpPath);
        if ($newBytes > 0 && $newBytes < (int) ($originalBytes * 0.95)) {
            if (@rename($tmpPath, $originalPath)) {
                return [
                    'compressed' => true,
                    'original_bytes' => $originalBytes,
                    'final_bytes' => $newBytes,
                    'method' => $method,
                ];
            }
        }

        @unlink($tmpPath);
        return ['compressed' => false, 'original_bytes' => $originalBytes, 'final_bytes' => $originalBytes, 'method' => null];
    }
}

