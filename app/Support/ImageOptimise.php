<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Réduit le poids des images téléversées avant stockage (GD suffit, pas de dépendance ajoutée).
 * Les logos (Excel via PhpSpreadsheet, PDF) doivent rester en PNG/JPEG : seul le redimensionnement
 * s'applique. Les photos produits ne sont jamais exportées : elles peuvent passer en WebP.
 */
class ImageOptimise
{
    /** Redimensionne (jamais d'agrandissement) en conservant le format d'origine. */
    public static function redimensionner(UploadedFile $fichier, string $dossier, int $coteMax): string
    {
        $image = self::charger($fichier);
        if (! $image) {
            return $fichier->store($dossier, 'public');
        }

        $extension = strtolower($fichier->getClientOriginalExtension()) ?: 'png';
        $reduite = self::redimensionnerImage($image, $coteMax);
        $chemin = $dossier.'/'.Str::random(40).'.'.$extension;

        Storage::disk('public')->put($chemin, self::encoder($reduite, $extension));
        imagedestroy($reduite);

        return $chemin;
    }

    /** Redimensionne et convertit en WebP (photos produits : affichées uniquement, jamais exportées). */
    public static function versWebp(UploadedFile $fichier, string $dossier, int $coteMax, int $qualite = 82): string
    {
        $image = self::charger($fichier);
        if (! $image || ! function_exists('imagewebp')) {
            return $fichier->store($dossier, 'public');
        }

        $reduite = self::redimensionnerImage($image, $coteMax);
        imagepalettetotruecolor($reduite);
        imagealphablending($reduite, true);
        imagesavealpha($reduite, true);

        ob_start();
        imagewebp($reduite, null, $qualite);
        $donnees = ob_get_clean();
        imagedestroy($reduite);

        $chemin = $dossier.'/'.Str::random(40).'.webp';
        Storage::disk('public')->put($chemin, $donnees);

        return $chemin;
    }

    private static function redimensionnerImage(GdImage $image, int $coteMax): GdImage
    {
        $largeur = imagesx($image);
        $hauteur = imagesy($image);
        $echelle = min(1, $coteMax / max($largeur, $hauteur));
        if ($echelle >= 1) {
            return $image;
        }

        $reduite = imagescale($image, (int) round($largeur * $echelle), (int) round($hauteur * $echelle));
        imagedestroy($image);

        return $reduite;
    }

    private static function charger(UploadedFile $fichier): ?GdImage
    {
        $donnees = @file_get_contents($fichier->getRealPath());
        $image = $donnees !== false ? @imagecreatefromstring($donnees) : false;

        return $image ?: null;
    }

    private static function encoder(GdImage $image, string $extension): string
    {
        ob_start();
        match ($extension) {
            'png' => imagepng($image, null, 6),
            'webp' => imagewebp($image, null, 82),
            default => imagejpeg($image, null, 85),
        };

        return ob_get_clean();
    }
}
