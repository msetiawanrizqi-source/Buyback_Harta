<x-filament-panels::page>
    <ol class="receipt-progress" aria-label="Tahapan transaksi buyback">
        <li class="receipt-progress-step is-active">
            <span class="receipt-progress-number">1</span>
            <span class="receipt-progress-copy">
                <strong>Informasi penerimaan</strong>
                <small>Sedang berlangsung</small>
            </span>
        </li>
        <li class="receipt-progress-step">
            <span class="receipt-progress-number">2</span>
            <span class="receipt-progress-copy">
                <strong>Verifikasi buyback</strong>
                <small>Menunggu</small>
            </span>
        </li>
        <li class="receipt-progress-step">
            <span class="receipt-progress-number">3</span>
            <span class="receipt-progress-copy">
                <strong>Penyelesaian</strong>
                <small>Menunggu</small>
            </span>
        </li>
    </ol>

    <form wire:submit="save">
        {{ $this->form }}

        <div class="receipt-form-actions">
            <x-filament::button type="submit" icon="heroicon-o-arrow-right">
                Simpan &amp; lanjut verifikasi
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
