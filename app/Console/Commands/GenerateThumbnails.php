<?php

namespace App\Console\Commands;

use App\Models\Room;
use App\Support\Thumbnail;
use Illuminate\Console\Command;

class GenerateThumbnails extends Command
{
    protected $signature = 'thumbs:generate';

    protected $description = 'Создаёт уменьшенные копии фотографий номеров для главной страницы';

    public function handle(): int
    {
        $paths = Room::query()->with('previewImages')->get()
            ->flatMap(fn (Room $room) => $room->previewImages)
            ->map(fn ($image) => $image->path . $image->name . '.' . $image->extension)
            ->unique();

        $failed = 0;

        foreach ($paths as $path) {
            if (Thumbnail::isReady($path)) {
                $this->line("уже есть  {$path}");
            } elseif (Thumbnail::generate($path)) {
                $this->info("создано   {$path}");
            } else {
                $failed++;
                $this->error("не вышло  {$path}");
            }
        }

        $this->newLine();
        $this->line('Всего фото: ' . $paths->count() . ', не удалось: ' . $failed);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
