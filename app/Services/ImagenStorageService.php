<?php

namespace App\Services;

use App\Models\Pedido;
use App\Models\QuoteRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Servicio centralizado para almacenamiento, compresión WebP,
 * eliminación segura y resolución de rutas absolutas de imágenes.
 */
class ImagenStorageService
{
    /**
     * Guarda una imagen en el disco público, opcionalmente redimensionando
     * y comprimiendo a formato WebP cuando GD lo soporta.
     */
    public function guardar(
        UploadedFile $archivo,
        string $directorio,
        bool $comprimirWebp = false,
        int $anchoMaximo = 1200,
        int $calidad = 80
    ): string {
        if (!$comprimirWebp) {
            return $archivo->store($directorio, 'public');
        }

        if (!function_exists('imagewebp')) {
            return $archivo->store($directorio, 'public');
        }

        $rutaOrigen = $archivo->getRealPath();
        $info       = $rutaOrigen ? @getimagesize($rutaOrigen) : false;
        $mime       = $info['mime'] ?? '';

        switch ($mime) {
            case 'image/jpeg':
                $imagenOriginal = @imagecreatefromjpeg($rutaOrigen);
                break;
            case 'image/png':
                $imagenOriginal = @imagecreatefrompng($rutaOrigen);
                break;
            case 'image/webp':
                $imagenOriginal = @imagecreatefromwebp($rutaOrigen);
                break;
            default:
                return $archivo->store($directorio, 'public');
        }

        if (!$imagenOriginal) {
            return $archivo->store($directorio, 'public');
        }

        $anchoOriginal = imagesx($imagenOriginal);
        $altoOriginal  = imagesy($imagenOriginal);

        if ($anchoOriginal > $anchoMaximo) {
            $nuevoAncho = $anchoMaximo;
            $nuevoAlto  = (int) (($altoOriginal / $anchoOriginal) * $anchoMaximo);
        } else {
            $nuevoAncho = $anchoOriginal;
            $nuevoAlto  = $altoOriginal;
        }

        $lienzo = imagecreatetruecolor($nuevoAncho, $nuevoAlto);

        imagealphablending($lienzo, false);
        imagesavealpha($lienzo, true);

        imagecopyresampled(
            $lienzo,
            $imagenOriginal,
            0,
            0,
            0,
            0,
            $nuevoAncho,
            $nuevoAlto,
            $anchoOriginal,
            $altoOriginal
        );

        $nombreArchivo      = Str::random(40) . '.webp';
        $rutaAlmacenamiento = trim($directorio, '/') . '/' . $nombreArchivo;

        ob_start();
        imagewebp($lienzo, null, $calidad);
        $contenidoComprimido = ob_get_clean();

        Storage::disk('public')->put($rutaAlmacenamiento, $contenidoComprimido);

        imagedestroy($imagenOriginal);
        imagedestroy($lienzo);

        return $rutaAlmacenamiento;
    }

    /**
     * Elimina de forma segura una imagen del disco público sin lanzar excepciones.
     */
    public function eliminar(?string $rutaRelativa): void
    {
        if ($rutaRelativa === null) {
            return;
        }

        $limpia = ltrim(trim($rutaRelativa), '/');

        if ($limpia === '' || str_contains($limpia, '..') || str_contains($limpia, "\0")) {
            return;
        }

        try {
            if (Storage::disk('public')->exists($limpia)) {
                Storage::disk('public')->delete($limpia);
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo eliminar la imagen del disco público: ' . $e->getMessage());
        }
    }

    /**
     * Resuelve la ruta física absoluta en disco para uso en DomPDF,
     * bloqueando intentos de path traversal y verificando que el archivo exista.
     */
    public function resolverRutaAbsoluta(?string $rutaRelativa): ?string
    {
        if (!$rutaRelativa) {
            return null;
        }

        $relativa = ltrim($rutaRelativa, '/');

        if ($relativa === '' || str_contains($relativa, '..') || str_contains($relativa, "\0")) {
            return null;
        }

        $candidatas = [
            storage_path('app/public/' . $relativa),
            public_path('storage/' . $relativa),
        ];

        foreach ($candidatas as $ruta) {
            if (is_file($ruta)) {
                return $ruta;
            }
        }

        return null;
    }

    /**
     * Resuelve la ruta absoluta de la imagen de referencia de un pedido,
     * priorizando la imagen propia del pedido y cayendo a la solicitud web BTO.
     */
    public function resolverRutaPedido(Pedido $pedido): ?string
    {
        $relativa = null;

        if ($pedido->imagen_referencia) {
            $relativa = $pedido->imagen_referencia;
        } elseif ($pedido->quote_request_id) {
            $solicitud = $pedido->relationLoaded('quoteRequest')
                ? $pedido->quoteRequest
                : QuoteRequest::find($pedido->quote_request_id);

            if ($solicitud && $solicitud->imagen_path) {
                $relativa = $solicitud->imagen_path;
            }
        }

        return $this->resolverRutaAbsoluta($relativa);
    }
}
