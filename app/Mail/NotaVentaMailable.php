<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Mail\Mailables\Attachment;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Pedido;
use App\Models\QuoteRequest;

class NotaVentaMailable extends Mailable
{
    use Queueable, SerializesModels;

    public $pedido;

    /**
     * Recibimos el pedido completo desde el controlador
     */
    public function __construct(Pedido $pedido)
    {
        $this->pedido = $pedido;
    }

    /**
     * Configuramos el Asunto del correo
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Nota de Venta Oficial - Pedido #' . $this->pedido->id,
        );
    }

    /**
     * Configuramos la vista HTML que será el "cuerpo" del correo
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.nota_venta',
        );
    }

    /**
     * Aquí generamos el PDF On-the-Fly y lo adjuntamos
     */
    public function attachments(): array
    {
        $pedido = $this->pedido;
        $pedido->loadMissing('materiales');

        $esCotizacionRapida = false;
        $tituloTipoPedido   = 'Bastones de Cachiporrera';

        if (
            $pedido->materiales->count() === 1
            && str_starts_with($pedido->materiales->first()->nombre_material, '[COTI-RÁPIDA]')
        ) {
            $esCotizacionRapida = true;
            $tituloTipoPedido   = 'Manualidades / Encargo Especial';

            $nombreLimpio = trim(str_replace('[COTI-RÁPIDA]', '', $pedido->materiales->first()->nombre_material));
            $pedido->materiales->first()->nombre_material = $nombreLimpio;
        }

        $rutaImagenPdf = $this->resolverRutaImagenPedido($pedido);

        // 1. Renderizamos el PDF en la memoria usando tu vista comercial
        $pdf = Pdf::loadView('reportes.nota', compact(
            'pedido',
            'esCotizacionRapida',
            'tituloTipoPedido',
            'rutaImagenPdf'
        ));

        // 2. Lo adjuntamos directamente como un archivo al correo
        return [
            Attachment::fromData(fn () => $pdf->output(), 'Nota_Venta_' . $this->pedido->id . '.pdf')
                    ->withMime('application/pdf'),
        ];
    }

    /**
     * Resuelve la ruta absoluta de la imagen de referencia del pedido
     * (misma lógica segura que CotizadorController::resolverRutaImagenPedido).
     */
    private function resolverRutaImagenPedido(Pedido $pedido): ?string
    {
        $relativa = null;

        if ($pedido->imagen_referencia) {
            $relativa = $pedido->imagen_referencia;
        } elseif ($pedido->quote_request_id) {
            $solicitud = QuoteRequest::find($pedido->quote_request_id);
            if ($solicitud && $solicitud->imagen_path) {
                $relativa = $solicitud->imagen_path;
            }
        }

        if (!$relativa) {
            return null;
        }

        $relativa = ltrim($relativa, '/');

        if (str_contains($relativa, '..') || str_contains($relativa, "\0")) {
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
}
