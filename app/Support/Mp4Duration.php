<?php

namespace App\Support;

final class Mp4Duration
{
    public static function seconds(string $path): ?float
    {
        $stream = fopen($path, 'rb');
        if (!$stream) return null;

        try {
            $size = fstat($stream)['size'];
            $movie = self::findBox($stream, 0, $size, 'moov');
            if (!$movie) return null;
            $header = self::findBox($stream, $movie[0], $movie[1], 'mvhd');
            if (!$header || $header[1] - $header[0] < 20) return null;
            fseek($stream, $header[0]);
            $data = fread($stream, min(32, $header[1] - $header[0]));
            $version = ord($data[0]);
            $format = match ($version) {
                0 => strlen($data) >= 20 ? 'Nscale/Nduration' : null,
                1 => strlen($data) >= 32 ? 'Nscale/Jduration' : null,
                default => null,
            };
            if (!$format) return null;
            $timing = unpack($format, $data, $version === 1 ? 20 : 12);

            return $timing['scale'] > 0 && $timing['duration'] > 0
                ? $timing['duration'] / $timing['scale'] : null;
        } finally {
            fclose($stream);
        }
    }

    private static function findBox($stream, int $start, int $end, string $type): ?array
    {
        for ($position = $start; $position + 8 <= $end; $position += $size) {
            fseek($stream, $position);
            $header = fread($stream, 8);
            if (strlen($header) !== 8) return null;
            $box = unpack('Nsize/a4type', $header);
            $size = $box['size'];
            $offset = 8;
            if ($size === 1) {
                $extended = fread($stream, 8);
                if (strlen($extended) !== 8) return null;
                $size = unpack('J', $extended)[1];
                $offset = 16;
            } elseif ($size === 0) {
                $size = $end - $position;
            }
            if ($size < $offset || $size > $end - $position) return null;
            if ($box['type'] === $type) return [$position + $offset, $position + $size];
        }

        return null;
    }
}
