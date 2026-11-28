<?php

namespace App\Http\Controllers;

use App\Mail\MensajeContactoMail;
use App\Rules\RecaptchaV3;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class ContactoController extends Controller
{
    public function enviar(Request $request)
    {
        $recaptchaRules = app()->environment('production')
            ? ['required', 'string', new RecaptchaV3()]
            : ['nullable', 'string'];

        $datos = $request->validate([
            'nombre'               => 'required|string|max:100',
            'correo'               => 'required|email|max:150',
            'telefono'             => 'nullable|string|max:20',
            'asunto'               => 'required|string|max:150',
            'mensaje'              => 'required|string|max:2000',
            'g-recaptcha-response' => $recaptchaRules,
        ]);

        // Destinatario: el correo del taller (ajusta si usas otro, ej. config('mail.contacto'))
        Mail::to(config('mail.from.address'))->send(new MensajeContactoMail($datos));

        return back()->with('success', 'Tu mensaje fue enviado correctamente. Te responderemos pronto.');
    }
}