<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class BuildResponsiveImages extends Command
{
    protected $signature = 'images:responsive {--check : Verify that every generated image and the manifest are up to date}';

    protected $description = 'Generate responsive WebP variants and update the responsive image manifest';

    /**
     * @var array<int, string>
     */
    private array $supportedExtensions = ['jpg', 'jpeg', 'png', 'webp'];

    public function handle(): int
    {
        $manifest = $this->buildManifest();

        if ($this->option('check')) {
            return $this->check($manifest);
        }

        $this->generate($manifest);
        $this->writeManifest($manifest);

        $this->info('Responsive images generated.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildManifest(): array
    {
        $images = [];

        foreach ($this->sourceFiles() as $file) {
            $source = $this->dimensions($file->getPathname());

            if ($source === null) {
                $this->warn("Skipping unreadable image: {$file->getPathname()}");

                continue;
            }

            [$width, $height] = $source;
            $src = $this->publicUrl($file->getPathname());
            $variants = [];

            if ($width <= (int) config('images.native_max_width')) {
                $variants[] = [
                    'path' => $src,
                    'width' => $width,
                    'height' => $height,
                    'generated' => false,
                ];
            }

            foreach ((array) config('images.widths') as $targetWidth) {
                $targetWidth = (int) $targetWidth;

                if ($targetWidth >= $width) {
                    continue;
                }

                $path = $this->outputPath($file->getPathname(), $targetWidth);

                $variants[] = [
                    'path' => $this->publicUrl($path),
                    'width' => $targetWidth,
                    'height' => max(1, (int) round($height * ($targetWidth / $width))),
                    'generated' => true,
                ];
            }

            usort($variants, fn (array $a, array $b): int => $a['width'] <=> $b['width']);

            $images[$src] = [
                'width' => $width,
                'height' => $height,
                'source_hash' => (string) hash_file('sha256', $file->getPathname()),
                'variants' => $variants,
            ];
        }

        ksort($images);

        return [
            'version' => 1,
            'images' => $images,
        ];
    }

    /**
     * @return array<int, SplFileInfo>
     */
    private function sourceFiles(): array
    {
        $files = [];
        $output = rtrim((string) config('images.output'), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $exclude = (array) config('images.exclude');

        foreach ((array) config('images.paths') as $path) {
            if (! is_dir($path)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path));

            foreach ($iterator as $file) {
                if (! $file instanceof SplFileInfo || ! $file->isFile()) {
                    continue;
                }

                $pathname = $file->getPathname();

                if (str_starts_with($pathname, $output)) {
                    continue;
                }

                if (! in_array(strtolower($file->getExtension()), $this->supportedExtensions, true)) {
                    continue;
                }

                foreach ($exclude as $pattern) {
                    if (fnmatch((string) $pattern, $file->getFilename())) {
                        continue 2;
                    }
                }

                $files[] = $file;
            }
        }

        usort($files, fn (SplFileInfo $a, SplFileInfo $b): int => strcmp($a->getPathname(), $b->getPathname()));

        return $files;
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function dimensions(string $path): ?array
    {
        $size = @getimagesize($path);

        if ($size === false) {
            return null;
        }

        return [(int) $size[0], (int) $size[1]];
    }

    private function publicUrl(string $path): string
    {
        $public = rtrim(public_path(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        return '/'.str_replace('\\', '/', str_replace($public, '', $path));
    }

    private function outputPath(string $source, int $width): string
    {
        $output = rtrim((string) config('images.output'), DIRECTORY_SEPARATOR);
        $sourceRoot = rtrim((string) config('images.source_root'), DIRECTORY_SEPARATOR);
        $sourceRelative = ltrim(str_replace($sourceRoot, '', $source), DIRECTORY_SEPARATOR);
        $directory = dirname($sourceRelative);
        $filename = pathinfo($sourceRelative, PATHINFO_FILENAME);

        return $output.DIRECTORY_SEPARATOR.($directory === '.' ? '' : $directory.DIRECTORY_SEPARATOR).$filename.'-'.$width.'.webp';
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function generate(array $manifest): void
    {
        foreach ($manifest['images'] as $src => $entry) {
            $source = public_path(ltrim($src, '/'));

            foreach ($entry['variants'] as $variant) {
                if (($variant['generated'] ?? true) === false) {
                    continue;
                }

                $path = public_path(ltrim($variant['path'], '/'));
                $this->resize($source, $path, $variant['width']);
            }
        }
    }

    private function resize(string $source, string $destination, int $width): void
    {
        if (! is_dir(dirname($destination)) && ! mkdir(dirname($destination), 0755, true) && ! is_dir(dirname($destination))) {
            throw new \RuntimeException('Unable to create directory: '.dirname($destination));
        }

        $contents = file_get_contents($source);
        $image = $contents === false ? false : @imagecreatefromstring($contents);

        if ($image === false) {
            throw new \RuntimeException("Unable to read image: {$source}");
        }

        try {
            imagepalettetotruecolor($image);

            $scaled = imagescale($image, $width, -1, IMG_BICUBIC);

            if ($scaled === false) {
                throw new \RuntimeException("Unable to resize image: {$source}");
            }

            try {
                imagealphablending($scaled, false);
                imagesavealpha($scaled, true);

                if (! imagewebp($scaled, $destination, (int) config('images.quality'))) {
                    throw new \RuntimeException("Unable to write image: {$destination}");
                }
            } finally {
                imagedestroy($scaled);
            }
        } finally {
            imagedestroy($image);
        }
    }

    /**
     * @param  array<string, mixed>  $expected
     */
    private function check(array $expected): int
    {
        $path = (string) config('images.manifest');
        $actual = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $problems = [];

        if (! is_array($actual) || $actual !== $expected) {
            $problems[] = 'The responsive image manifest is out of date.';
        }

        foreach ($expected['images'] as $entry) {
            foreach ($entry['variants'] as $variant) {
                if (! is_file(public_path(ltrim($variant['path'], '/')))) {
                    $problems[] = "Missing variant: {$variant['path']}";
                }
            }
        }

        if ($problems !== []) {
            foreach ($problems as $problem) {
                $this->error($problem);
            }

            return self::FAILURE;
        }

        $this->info('Responsive images are up to date.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function writeManifest(array $manifest): void
    {
        $path = (string) config('images.manifest');

        if (! is_dir(dirname($path)) && ! mkdir(dirname($path), 0755, true) && ! is_dir(dirname($path))) {
            throw new \RuntimeException('Unable to create directory: '.dirname($path));
        }

        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        file_put_contents($path, $json.PHP_EOL);
    }
}
