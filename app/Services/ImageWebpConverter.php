<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class ImageWebpConverter
{
    /**
     * Konversi file gambar ke WebP dengan batas lebar maksimum.
     * Menggunakan PHP GD jika mendukung WebP, atau Node sharp sebagai fallback.
     *
     * @return bool true jika konversi berhasil menghasilkan $outputPath
     */
    public function convert(
        string $inputPath,
        string $outputPath,
        int $maxWidth = 1600,
        int $quality = 80,
        bool $isLogo = false
    ): bool {
        if (!is_file($inputPath)) {
            return false;
        }

        $dir = dirname($outputPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // 1. Coba Node + sharp jika script tersedia
        $script = resource_path('scripts/convert-to-webp.mjs');
        if (is_file($script) && is_dir(base_path('node_modules/sharp'))) {
            $process = new Process([
                'node',
                $script,
                $inputPath,
                $outputPath,
                (string) $maxWidth,
                (string) $quality,
                $isLogo ? '1' : '0',
            ], base_path());
            $process->setTimeout(30);
            $process->run();

            if ($process->isSuccessful() && is_file($outputPath) && filesize($outputPath) > 0) {
                return true;
            }

            Log::warning('ImageWebpConverter (sharp) gagal: ' . $process->getErrorOutput());
        }

        // 2. Fallback ke PHP GD jika imagewebp tersedia
        if (function_exists('imagewebp')) {
            return $this->convertWithGd($inputPath, $outputPath, $maxWidth, $quality);
        }

        return false;
    }

    protected function convertWithGd(string $inputPath, string $outputPath, int $maxWidth, int $quality): bool
    {
        $info = @getimagesize($inputPath);
        if (!$info) {
            return false;
        }

        [$width, $height, $type] = $info;
        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($inputPath),
            IMAGETYPE_PNG => @imagecreatefrompng($inputPath),
            IMAGETYPE_GIF => @imagecreatefromgif($inputPath),
            default => null,
        };

        if (!$src) {
            return false;
        }

        $dst = $src;
        if ($maxWidth > 0 && $width > $maxWidth) {
            $newWidth = $maxWidth;
            $newHeight = (int) round($height * ($maxWidth / $width));
            $resized = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $src, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            imagedestroy($src);
            $dst = $resized;
        } else {
            imagepalettetotruecolor($dst);
            imagealphablending($dst, true);
            imagesavealpha($dst, true);
        }

        $ok = @imagewebp($dst, $outputPath, $quality);
        imagedestroy($dst);

        return $ok && is_file($outputPath) && filesize($outputPath) > 0;
    }
}
