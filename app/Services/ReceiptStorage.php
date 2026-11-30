<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Fotos de facturas. Se guardan en el disco privado (solo se ven con sesión de la familia)
 * y se vuelven a codificar: pesan menos y pierden los metadatos (ubicación, equipo).
 */
class ReceiptStorage
{
    private const MAX_SIDE = 1600;

    public const RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=8000,max_height=8000'];

    public function store(UploadedFile $file, int $householdId): string
    {
        $img = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $img) {
            throw ValidationException::withMessages(['receipt' => 'No pudimos leer la foto. Intenta tomarla de nuevo.']);
        }

        // Las cámaras guardan la foto acostada y anotan el giro en EXIF
        $orientation = function_exists('exif_read_data') && $file->getMimeType() === 'image/jpeg'
            ? (@exif_read_data($file->getRealPath())['Orientation'] ?? 1) : 1;
        if ($angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0) {
            $img = imagerotate($img, $angle, 0);
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        // Fondo blanco: un PNG transparente no debe quedar negro al pasar a JPG
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagejpeg($out, null, 80);
        $jpg = ob_get_clean();

        $path = "receipts/{$householdId}/".Str::uuid().'.jpg';
        Storage::disk('local')->put($path, $jpg);

        return $path;
    }
}
