@extends('layouts.web')

{{--
    Layout del checkout (Figma «11 · Flujo del cliente» → «Encabezado de compra»): barra azul noche con el logo y
    «🔒 Compra segura», sin menú, y los pasos 01 Carrito / 02 Datos y entrega / 03 Pago / 04 Confirmado. Cada pantalla
    define @section('checkout') y $step (2, 3 o 4).
--}}

@section('body-class', 'theme-neon os-checkout-page')
{{-- En la campaña la cabecera es la de la campaña (72 px), no la de compra segura (61 px). --}}
@section('main-class', \App\Support\CampaignRemate::active() ? 'pt-[89px]' : 'pt-[61px]')

@section('header-bar')
    <div class="bg-[#171515] font-['Manrope',sans-serif]">
        <div class="mx-auto flex h-[61px] max-w-[1440px] items-center justify-between px-4 sm:px-6 lg:px-[100px]">
            <a href="{{ route('web.home') }}" class="os-focus" aria-label="Overshark, volver a la tienda">
                <img src="{{ asset('images/landing-hombre/v5-logo-overshark-blanco.svg') }}" alt="Overshark" width="120" height="20" class="h-5 w-[120px]">
            </a>
            <p class="flex items-center gap-2 text-[12px] font-bold uppercase tracking-[0.52px] text-white sm:text-[13px]">
                <svg class="h-4 w-4 text-[#e8b54a]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 10V7a5 5 0 0 1 10 0v3h1a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1h1Zm2 0h6V7a3 3 0 0 0-6 0v3Z"/></svg>
                Compra segura
            </p>
        </div>
    </div>
@endsection

@section('footer')
    <footer class="border-t border-[#dedbd3] bg-white font-['Manrope',sans-serif]">
        <div class="mx-auto flex max-w-[1440px] flex-col gap-2 px-4 py-6 text-[12px] text-[#5f5c57] sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-[100px]">
            <p>© {{ now()->year }} Overshark. Precios en soles, impuestos incluidos.</p>
            <p class="flex flex-wrap gap-4">
                <a href="{{ route('web.contact') }}#faq" class="hover:text-[#171515]">Ayuda</a>
                <a href="{{ route('web.terms') }}" data-legal-open="terms" class="hover:text-[#171515]">Términos y condiciones</a>
                <a href="{{ route('web.privacy') }}" data-legal-open="privacy" class="hover:text-[#171515]">Política de privacidad</a>
                <a href="{{ route('web.claims.create') }}" class="hover:text-[#171515]">Libro de Reclamaciones</a>
            </p>
        </div>
    </footer>
@endsection

@section('content')
    {{-- Campaña: columna de celular (430 px, fondo DEMO4.0) como la landing; en la tienda no cambia. --}}
    <div class="os-checkout font-['Manrope',sans-serif] text-[#171515] {{ \App\Support\CampaignRemate::active() ? 'min-h-screen bg-[#f6f3ec]' : 'bg-white' }}">
        <div class="{{ \App\Support\CampaignRemate::active() ? 'mx-auto flex max-w-[430px] flex-col gap-7 px-4 pb-24 pt-6' : 'mx-auto flex max-w-[1440px] flex-col gap-7 px-4 pb-24 pt-8 sm:px-6 lg:px-[100px] lg:pt-10' }}">
            {{-- En la campaña todo el pago va en una sola pantalla: sin pasos 01–04. --}}
            @isset($step)
                @unless (\App\Support\CampaignRemate::active())
                    @include('web.checkout.partials.steps', ['step' => $step])
                @endunless
            @endisset

            @yield('checkout')
        </div>
    </div>
@endsection
