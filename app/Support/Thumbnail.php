<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Уменьшенные копии фотографий, загруженных через админку.
 *
 * Оригиналы бывают по 20 мегапикселей и 9 МБ; отдавать их в карусель нельзя —
 * страница весит десятки мегабайт, а браузер подвисает на распаковке.
 * Копии лежат рядом на публичном диске: thumbs/{ширина}/{путь оригинала}.jpg
 */
class Thumbnail
{
    /** Основное фото номера на десктопе. */
    public const LARGE = 1600;
    /** Основное фото номера на телефоне. */
    public const MEDIUM = 800;
    /** Миниатюра-переключатель 36×36. */
    public const MINI = 120;

    public const WIDTHS = [self::LARGE, self::MEDIUM, self::MINI];

    private const QUALITY = 80;

    /** URL копии нужной ширины; пока копии нет — URL оригинала. */
    public static function url(string $path, int $width): string
    {
        $thumb = self::thumbPath($path, $width);

        return '/storage/' . (Storage::disk('public')->exists($thumb) ? $thumb : ltrim($path, '/'));
    }

    public static function isReady(string $path): bool
    {
        foreach (self::WIDTHS as $width) {
            if (!Storage::disk('public')->exists(self::thumbPath($path, $width))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Создаёт недостающие копии. Возвращает false, если сделать их не вышло
     * (нет GD, не хватает памяти, битый файл) — тогда сайт отдаёт оригинал.
     */
    public static function generate(string $path): bool
    {
        if (self::isReady($path)) {
            return true;
        }

        try {
            $done = self::resize($path);
        } catch (Throwable $e) {
            report($e);
            $done = false;
        }

        if (!$done) {
            // Иначе неподдающийся файл заново распаковывался бы на каждом заходе.
            Cache::put(self::failedKey($path), true, now()->addDay());
        }

        return $done;
    }

    /**
     * Подстраховка на случай, когда фото загрузили, а команду thumbs:generate
     * не запускали: доделываем копии прямо при открытии страницы, но не дольше
     * $seconds и только в одном запросе одновременно.
     */
    public static function generateWithin(array $paths, float $seconds): void
    {
        $pending = array_filter(
            $paths,
            fn (string $path) => !self::isReady($path) && !Cache::has(self::failedKey($path))
        );

        if (!$pending) {
            return;
        }

        $lock = Cache::lock('thumbnails', 60);

        if (!$lock->get()) {
            return;
        }

        try {
            $deadline = microtime(true) + $seconds;

            foreach ($pending as $path) {
                self::generate($path);

                if (microtime(true) >= $deadline) {
                    break;
                }
            }
        } finally {
            $lock->release();
        }
    }

    private static function failedKey(string $path): string
    {
        return 'thumbnail-failed:' . md5($path);
    }

    private static function thumbPath(string $path, int $width): string
    {
        $path = ltrim($path, '/');
        $withoutExtension = preg_replace('/\.[^.\/]+$/', '', $path);

        return "thumbs/{$width}/{$withoutExtension}.jpg";
    }

    private static function resize(string $path): bool
    {
        if (!function_exists('imagecreatetruecolor')) {
            return false;
        }

        $disk = Storage::disk('public');
        $source = $disk->path(ltrim($path, '/'));
        $info = is_file($source) ? @getimagesize($source) : false;

        if (!$info) {
            return false;
        }

        $orientation = self::exifOrientation($source, $info[2]);

        // Поворот создаёт вторую полноразмерную копию в памяти.
        if (!self::reserveMemory($info[0], $info[1], $orientation === 1 ? 1 : 2)) {
            return false;
        }

        $image = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false,
            default => false,
        };

        if (!$image) {
            return false;
        }

        $image = self::applyOrientation($image, $orientation);

        // От большей копии к меньшей: каждую следующую делаем из предыдущей,
        // чтобы не пересчитывать 20 мегапикселей три раза.
        $widths = self::WIDTHS;
        rsort($widths);

        foreach ($widths as $width) {
            $sourceWidth = imagesx($image);
            $sourceHeight = imagesy($image);
            $targetWidth = min($width, $sourceWidth);
            $targetHeight = max(1, (int) round($sourceHeight * $targetWidth / $sourceWidth));

            $resized = imagecreatetruecolor($targetWidth, $targetHeight);
            // У PNG бывает прозрачность, в JPEG она стала бы чёрной.
            imagefill($resized, 0, 0, imagecolorallocate($resized, 255, 255, 255));
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);
            imagedestroy($image);
            $image = $resized;

            $target = $disk->path(self::thumbPath($path, $width));
            if (is_file($target)) {
                continue;
            }

            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0775, true);
            }

            // Пишем во временный файл: посетитель не должен получить недописанную картинку.
            $temporary = $target . '.' . uniqid('', true) . '.tmp';
            imageinterlace($image, true);

            if (!imagejpeg($image, $temporary, self::QUALITY) || !rename($temporary, $target)) {
                @unlink($temporary);
                imagedestroy($image);

                return false;
            }
        }

        imagedestroy($image);

        return true;
    }

    /** GD держит картинку в памяти несжатой: 20 Мп — это около 100 МБ. */
    private static function reserveMemory(int $width, int $height, int $copies): bool
    {
        $required = memory_get_usage() + $width * $height * 5 * $copies + 32 * 1024 * 1024;
        $limit = self::memoryLimit();

        if ($limit < 0 || $required <= $limit) {
            return true;
        }

        @ini_set('memory_limit', (string) $required);

        $limit = self::memoryLimit();

        return $limit < 0 || $required <= $limit;
    }

    private static function memoryLimit(): int
    {
        $limit = trim((string) ini_get('memory_limit'));

        if ($limit === '' || $limit === '-1') {
            return -1;
        }

        $value = (int) $limit;

        return match (strtolower(substr($limit, -1))) {
            'g' => $value * 1024 ** 3,
            'm' => $value * 1024 ** 2,
            'k' => $value * 1024,
            default => $value,
        };
    }

    /** Фото с телефона хранится «лёжа», а поворот записан в EXIF — GD его не читает. */
    private static function exifOrientation(string $source, int $type): int
    {
        if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
            return 1;
        }

        $orientation = (int) (@exif_read_data($source)['Orientation'] ?? 1);

        return $orientation >= 2 && $orientation <= 8 ? $orientation : 1;
    }

    private static function applyOrientation(\GdImage $image, int $orientation): \GdImage
    {
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };

        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated) {
                imagedestroy($image);
                $image = $rotated;
            }
        }

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }
}
