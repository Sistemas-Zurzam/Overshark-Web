@extends('layouts.web')

{{--
    Contacto, con el diseño del prototipo «overshark-web-completa» (02/12/2026, tienda.js informationPage «contacto»):
    cabecera oscura «Contáctanos», paneles de correo, horario y envíos, el formulario «Escríbenos» con ayuda al costado
    (WhatsApp, tienda online y Libro de Reclamaciones) y las preguntas frecuentes.
    El formulario sigue guardándose en contact_messages (Admin → Mensajes). Correo, horario, WhatsApp, costos de envío y
    preguntas salen de Admin → Contenido de la tienda. Desde Bravos (?marca=bravos) se ve con su color.
    Estilos: resources/css/brand-home.css (.bh, .info-*, .contact-*).
--}}

@section('title', 'Contacto | Overshark')
@section('meta_description', 'Escríbenos: consultas sobre pedidos, productos, tallas, cambios y ventas por mayor en Overshark.')

@php
    $bravos = ($brandPage ?? null)?->slug === 'bravos';
    $girls = ! $bravos && session('storefront.line') === 'mujer';
    $theme = $bravos ? 'bravos' : ($girls ? 'girls' : 'os');
    $whatsappUrl = \App\Models\BrandSetting::current()->whatsappUrl();
    $email = \App\Support\SiteContent::get('contacto.email');
    $faqs = \App\Support\SiteContent::faqs();
    $invalid = fn (string $field) => $errors->has($field) ? 'aria-invalid=true aria-describedby='.$field.'-error' : '';
@endphp

@section('body-class', ['os' => 'theme-neon', 'girls' => 'theme-neon theme-girls', 'bravos' => 'theme-neon theme-bravos'][$theme])

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@400;500;600;700;800;900&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/brand-home.css'])
@endpush

@section('content')
    <div class="bh bh-shop" data-theme="{{ $theme }}">
        <div class="wrap section">
            <div class="info-page contact-page">
                <header class="info-header">
                    <p class="eyebrow">Contacto</p>
                    <h1 class="page-title">{{ \App\Support\SiteContent::get('contacto.titulo') }}</h1>
                    <p>{{ \App\Support\SiteContent::t((string) \App\Support\SiteContent::get('contacto.intro')) }}</p>
                </header>

                <div class="info-brands">
                    <section class="info-panel"><h2>Correo</h2><p><a class="text-link" href="mailto:{{ $email }}">{{ $email }}</a></p></section>
                    <section class="info-panel"><h2>Horario de atención</h2><p>{{ \App\Support\SiteContent::get('contacto.horario') }}</p></section>
                    <section class="info-panel"><h2>Envíos</h2>
                        <dl class="info-rates">
                            <div><dt>Delivery en Lima</dt><dd>{{ \App\Support\SiteContent::t('{lima}') }}</dd></div>
                            <div><dt>Envío por agencia Shalom</dt><dd>{{ \App\Support\SiteContent::t('{agencia}') }}</dd></div>
                            <div><dt>Recojo en almacén</dt><dd>Gratis</dd></div>
                        </dl>
                    </section>
                </div>

                <div class="contact-layout">
                    <section class="info-panel" aria-labelledby="contact-title">
                        @if (session('contact_sent'))
                            <div class="contact-sent" role="status">
                                <h2 id="contact-title">¡Mensaje enviado!</h2>
                                <p>{{ \App\Support\SiteContent::get('contacto.enviado') }}</p>
                                <a class="button primary" href="{{ route('web.contact', $bravos ? ['marca' => 'bravos'] : []) }}">Enviar otro mensaje</a>
                            </div>
                        @else
                            <h2 id="contact-title">{{ \App\Support\SiteContent::get('contacto.form_titulo') }}</h2>
                            <p>{{ \App\Support\SiteContent::t((string) \App\Support\SiteContent::get('contacto.form_intro')) }}</p>
                            <form class="contact-form" action="{{ route('web.contact.store') }}" method="POST" novalidate>
                                @csrf
                                @if ($bravos)<input type="hidden" name="marca" value="bravos">@endif
                                {{-- Campo trampa: las personas no lo ven; los bots lo llenan. --}}
                                <div class="contact-honeypot" aria-hidden="true"><label>No llenes este campo <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

                                <label>Nombre y apellido<input name="name" value="{{ old('name') }}" autocomplete="name" required maxlength="120" {{ $invalid('name') }}>
                                    @error('name')<span class="contact-error" id="name-error">{{ $message }}</span>@enderror</label>
                                <label>Correo electrónico<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required maxlength="180" {{ $invalid('email') }}>
                                    @error('email')<span class="contact-error" id="email-error">{{ $message }}</span>@enderror</label>
                                <label>Celular (opcional)<input type="tel" name="phone" value="{{ old('phone') }}" autocomplete="tel" inputmode="tel" maxlength="30" {{ $invalid('phone') }}>
                                    @error('phone')<span class="contact-error" id="phone-error">{{ $message }}</span>@enderror</label>
                                <label>Número de pedido (opcional)<input name="order_number" value="{{ old('order_number') }}" maxlength="60"></label>
                                <label>¿Cómo prefieres que te contactemos?<select name="prefers_contact" required {{ $invalid('prefers_contact') }}>
                                    @foreach ($preferences as $value => $label)
                                        <option value="{{ $value }}" @selected(old('prefers_contact', 'correo') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                    @error('prefers_contact')<span class="contact-error" id="prefers_contact-error">{{ $message }}</span>@enderror</label>
                                <label>Motivo<select name="subject" required {{ $invalid('subject') }}>
                                    <option value="">Elige una opción</option>
                                    @foreach ($subjects as $value => $label)
                                        <option value="{{ $value }}" @selected(old('subject') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                    @error('subject')<span class="contact-error" id="subject-error">{{ $message }}</span>@enderror</label>
                                <label class="contact-wide">Mensaje<textarea name="message" rows="5" required maxlength="2000" {{ $invalid('message') }}>{{ old('message') }}</textarea>
                                    @error('message')<span class="contact-error" id="message-error">{{ $message }}</span>@enderror</label>
                                <div class="contact-wide contact-consent">
                                    <input type="checkbox" id="contact-consent" name="privacy" value="1" @checked(old('privacy')) required {{ $invalid('privacy') }}>
                                    <div><label for="contact-consent">Acepto el tratamiento de mis datos para recibir respuesta a mi consulta.</label>
                                        <a href="{{ route('web.privacy') }}" data-legal-open="privacy" target="_blank" rel="noopener">Leer la política de privacidad</a>
                                        @error('privacy')<span class="contact-error" id="privacy-error">{{ $message }}</span>@enderror</div>
                                </div>
                                <div class="contact-wide contact-actions"><button class="button primary" type="submit">Enviar mensaje</button></div>
                            </form>
                        @endif
                    </section>

                    <aside class="info-content" aria-label="Otros canales de ayuda">
                        @if ($whatsappUrl)
                            <section class="info-panel"><h2>WhatsApp</h2><p>Te ayudamos con tallas, stock y el estado de tu pedido.</p>
                                <a class="button primary" href="{{ $whatsappUrl }}" target="_blank" rel="noopener">Abrir WhatsApp</a></section>
                        @endif
                        <section class="info-panel"><h2>Tienda online</h2><p>{{ \App\Support\SiteContent::t('Envíos a todo el Perú desde {desde}.') }}</p></section>
                        <section class="info-panel"><h2>Libro de Reclamaciones</h2><p>Accede al canal de quejas y reclamos.</p>
                            <a class="button outline" href="{{ route('web.claims.create') }}">Ver Libro de Reclamaciones</a></section>
                    </aside>
                </div>

                <section id="faq" class="info-content contact-faq" aria-labelledby="contact-faq-title">
                    <h2 id="contact-faq-title">Preguntas frecuentes</h2>
                    @foreach ($faqs as [$question, $answer])
                        <details class="info-panel info-faq" @if ($loop->first) open @endif><summary>{{ $question }}</summary><p>{{ $answer }}</p></details>
                    @endforeach
                </section>
            </div>
        </div>
    </div>
@endsection
