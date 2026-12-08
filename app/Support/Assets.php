<?php

namespace App\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Версии статики по времени изменения файла.
 *
 * Сервер кэширует css/js в браузере на неделю. Версия в адресе меняется только
 * вместе с файлом: без правок браузер берёт файл из кэша, после выкладки —
 * сразу скачивает новый.
 */
class Assets
{
    public static function url(string $path): string
    {
        $file = public_path(ltrim($path, '/'));

        return is_file($file) ? $path . '?v=' . filemtime($file) : $path;
    }

    /**
     * Адреса всех js-модулей из папки с версиями: ['/js/modals.js' => '/js/modals.js?v=…'].
     *
     * Версию в <script src> получает только входной файл, а его import'ы — нет,
     * и правки во вложенных модулях доходили до гостей с опозданием до недели.
     * Import map подставляет версию и для них. Браузеры без import map
     * (Safari до 16.4) просто грузят модули по обычным адресам, как раньше.
     */
    public static function modules(string $directory): array
    {
        $root = public_path(trim($directory, '/'));
        $modules = [];

        if (!is_dir($root)) {
            return $modules;
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            if ($file->getExtension() !== 'js') {
                continue;
            }

            $url = '/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen(public_path()) + 1));
            $modules[$url] = $url . '?v=' . $file->getMTime();
        }

        ksort($modules);

        return $modules;
    }

    public static function importMap(string $directory): string
    {
        return json_encode(
            ['imports' => self::modules($directory)],
            JSON_UNESCAPED_SLASHES | JSON_HEX_TAG
        );
    }
}
