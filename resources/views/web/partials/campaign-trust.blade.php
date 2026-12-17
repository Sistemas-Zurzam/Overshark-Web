{{-- Tarjeta de confianza de la campaña («Finaliza tu pedido», justo antes del pago). El RUC sale de COMPANY_RUC
     (config services.company.ruc): sin él, la frase se muestra sin RUC. Estilos: resources/css/campaign.css (.ckf-trust). --}}
@php($companyRuc = trim((string) config('services.company.ruc')))
<aside class="ckf-trust" aria-label="Compra con confianza">
    <svg class="ckf-trust__icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 5 6v5c0 4.4 2.9 8.4 7 10 4.1-1.6 7-5.6 7-10V6l-7-3Z"/><path d="m9 12 2 2 4-4"/></svg>
    <div class="ckf-trust__body">
        <p class="ckf-trust__title ckf-anton">10 años en el mercado</p>
        <p class="ckf-trust__sub">Empresa peruana formal{{ $companyRuc !== '' ? ' · RUC '.$companyRuc : '' }}</p>
        <p class="ckf-trust__text">Compra con confianza: te acompañamos por WhatsApp o correo y estamos pendientes de tu pedido hasta que lo recibas.</p>
        <p class="ckf-trust__blessing">Este pedido está protegido y bendecido por Dios.</p>
    </div>
</aside>
