<?php

namespace App\Console\Commands;

use App\Models\Media;
use App\Support\MediaStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Runs the image pipeline on photos stored before it existed (or all of them with --force). */
class MediaVariants extends Command
{
    protected $signature = 'vitrina:media-variants {--force : Rehacer también las fotos que ya tienen variantes}';

    protected $description = 'Crear las variantes WebP y la vista previa de las fotos que no las tienen';

    public function handle(): int
    {
        $done = 0;
        $failed = 0;

        // Photos belong to every site here, so the site scope is lifted on purpose.
        Media::query()->withoutGlobalScopes()->orderBy('id')->each(function (Media $media) use (&$done, &$failed): void {
            if (! $this->option('force') && ($media->variants ?? []) !== []) {
                return;
            }

            if (! Storage::disk($media->disk)->exists($media->path_original)) {
                $this->warn("Foto {$media->id}: no se encontró {$media->path_original}.");
                $failed++;

                return;
            }

            try {
                MediaStore::rebuild($media);
                $done++;
                $this->line("Foto {$media->id}: lista.");
            } catch (RuntimeException $exception) {
                $failed++;
                $this->warn("Foto {$media->id}: {$exception->getMessage()}");
            }
        });

        $this->info("Fotos procesadas: {$done}. Con problemas: {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
