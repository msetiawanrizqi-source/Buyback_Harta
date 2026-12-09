    <x-filament-panels::page>
    <ol class="receipt-progress" aria-label="Tahapan transaksi buyback">
        <li class="receipt-progress-step is-complete">
            <span class="receipt-progress-number">1</span>
            <span class="receipt-progress-copy">
                <strong>Informasi Penerimaan</strong>
                <small>Selesai</small>
            </span>
        </li>
        <li class="receipt-progress-step is-active">
            <span class="receipt-progress-number">2</span>
            <span class="receipt-progress-copy">
                <strong>Verifikasi BuyBack</strong>
                <small>Sedang berlangsung</small>
            </span>
        </li>
        <li @class(['receipt-progress-step', 'is-active' => $this->canCompleteTransaction()])>
            <span class="receipt-progress-number">3</span>
            <span class="receipt-progress-copy">
                <strong>Pemeriksaan Emas</strong>
                <small>Dimulai setelah target scan tercapai</small>
            </span>
        </li>
        <li @class(['receipt-progress-step', 'is-active' => $this->canCompleteTransaction()])>
            <span class="receipt-progress-number">4</span>
            <span class="receipt-progress-copy">
                <strong>Penyelesaian</strong>
                <small>{{ $this->canCompleteTransaction() ? 'Siap dikonfirmasi' : 'Menunggu pemeriksaan selesai' }}</small>
            </span>
        </li>
    </ol>

    <div class="buyback-verification-layout">
        <section
            class="buyback-scanner-card"
            x-data="buybackBarcodeScanner({ hardwareMode: @js(request()->query('scan_mode') === 'hardware') })"
        >
            <div class="buyback-scanner-heading">
                <div>
                    <h2>Scan QR code emas</h2>
                    <p>Scan hanya untuk Micro Goldbar dan Small Goldbar. Goldbar tidak dipindai pada tahap ini.</p>
                </div>
                <span class="buyback-scanner-ready" :class="{ 'is-active': cameraActive || scanMode === 'hardware' }">
                    <span></span>
                    <span x-text="cameraActive ? '' : (scanMode === 'hardware' ? '' : '')"></span>
                </span>
            </div>

            <div class="buyback-scan-mode" role="group" aria-label="Mode scan">
                <button
                    type="button"
                    class="buyback-scan-mode-button"
                    :class="{ 'is-active': scanMode === 'camera' }"
                    :aria-pressed="scanMode === 'camera'"
                    x-on:click="selectMode('camera')"
                >
                    <x-filament::icon icon="heroicon-o-camera" class="h-4 w-4" />
                    Kamera
                </button>
                <button
                    type="button"
                    class="buyback-scan-mode-button"
                    :class="{ 'is-active': scanMode === 'hardware' }"
                    :aria-pressed="scanMode === 'hardware'"
                    x-on:click="selectMode('hardware')"
                >
                    <x-filament::icon icon="heroicon-o-qr-code" class="h-4 w-4" />
                    Alat scanner USB/Bluetooth
                </button>
            </div>

            <div class="buyback-scan-area" :class="{ 'is-active': cameraActive }">
                <div
                    id="buyback-camera-reader"
                    x-ref="reader"
                    class="buyback-camera-reader"
                    x-show="scanMode === 'camera' && (cameraActive || cameraStarting)"
                    wire:ignore
                    aria-label="Tampilan scanner QR code"
                ></div>
                <div class="buyback-qr-placeholder" x-show="scanMode === 'camera' && ! cameraActive && ! cameraStarting">
                    <svg viewBox="0 0 100 100" role="img" aria-label="Contoh QR code">
                        <rect x="5" y="5" width="30" height="30" rx="2" />
                        <rect x="10" y="10" width="20" height="20" rx="1" fill="#fff" />
                        <rect x="15" y="15" width="10" height="10" />
                        <rect x="65" y="5" width="30" height="30" rx="2" />
                        <rect x="70" y="10" width="20" height="20" rx="1" fill="#fff" />
                        <rect x="75" y="15" width="10" height="10" />
                        <rect x="5" y="65" width="30" height="30" rx="2" />
                        <rect x="10" y="70" width="20" height="20" rx="1" fill="#fff" />
                        <rect x="15" y="75" width="10" height="10" />
                        <path d="M40 5h5v5h-5zM50 5h5v10h-5zM40 15h5v10h-5zM50 25h10v5H50zM40 35h10v5H40zM55 35h5v10h-5zM65 40h10v5H65zM80 40h5v10h-5zM90 40h5v10h-5zM40 50h5v10h-5zM50 45h5v10h-5zM60 50h10v5H60zM75 55h5v10h-5zM40 65h5v10h-5zM50 60h10v5H50zM65 65h5v10h-5zM80 60h5v10h-5zM90 65h5v10h-5zM40 80h10v5H40zM55 75h5v10h-5zM65 85h10v5H65zM80 80h5v15h-5zM90 85h5v10h-5z" />
                    </svg>
                    <button
                        type="button"
                        class="buyback-camera-button"
                        x-on:click="startCamera"
                        x-bind:disabled="cameraStarting"
                    >
                        <x-filament::icon icon="heroicon-o-camera" class="h-4 w-4" />
                        <span x-text="cameraStarting ? 'Menghubungkan kamera...' : (cameraError ? 'Coba lagi' : 'Nyalakan kamera')"></span>
                    </button>
                </div>
                <button
                    type="button"
                    class="buyback-camera-stop"
                    x-show="cameraActive"
                    x-on:click="stopCamera(true)"
                >
                    Hentikan kamera
                </button>
                <div class="buyback-hardware-scanner" x-show="scanMode === 'hardware'" x-cloak>
                    <x-filament::icon icon="heroicon-o-qr-code" class="h-10 w-10" />
                    <h3>Siap menerima scan</h3>
                    <p>Klik kolom ini, lalu arahkan alat scanner ke QR code. Hasil scan akan diproses otomatis.</p>
                    <input
                        x-ref="hardwareInput"
                        x-model="hardwareCode"
                        x-on:input="queueHardwareScan"
                        x-on:keydown.enter.prevent="submitHardwareScan"
                        type="text"
                        inputmode="none"
                        autocomplete="off"
                        autocapitalize="off"
                        spellcheck="false"
                        maxlength="255"
                        placeholder="Klik di sini lalu scan QR code"
                        aria-label="Kolom input hasil alat scanner QR"
                    />
                    <small>Pastikan kursor tetap berada di kolom scan. Scanner yang mengirim Enter akan langsung diproses.</small>
                </div>
            </div>

            <p
                class="buyback-scan-status"
                x-show="cameraMessage"
                x-text="cameraMessage"
                aria-live="polite"
                :class="{ 'is-active': cameraActive || scanMode === 'hardware', 'is-error': cameraError }"
            ></p>
            @if ($qresStatus || $scanStatus)
                <p
                    x-show="!cameraMessage"
                    @class([
                        'buyback-scan-result',
                        'is-success' => $qresStatus ? $qresWasVerified : $barcodeWasRecognized,
                        'is-error' => $qresStatus ? ! $qresWasVerified : ! $barcodeWasRecognized,
                    ])
                    role="status"
                >
                    <span aria-hidden="true">{{ $qresStatus ? ($qresWasVerified ? '●' : '!') : ($barcodeWasRecognized ? '●' : '!') }}</span>
                    {{ $qresStatus ?? $scanStatus }}
                </p>
            @else
                <p class="buyback-scanner-hint" x-show="!cameraMessage">
                    Pastikan satu QR code terlihat utuh di layar kamera. Identitas emas akan ditampilkan setelah berhasil dipindai.
                </p>
            @endif

            <section class="mt-6 border-t border-gray-200 pt-4 dark:border-gray-700">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="m-0 text-sm text-gray-600 dark:text-gray-300">
                        QR atau barcode tidak terbaca? Cari kode produk Micro Goldbar atau Small Goldbar.
                    </p>
                    <x-filament::button
                        type="button"
                        color="gray"
                        icon="heroicon-o-identification"
                        wire:click="toggleManualCodeInput"
                    >
                        {{ $manualCodeInputVisible ? 'Tutup pencarian' : 'Cari kode QR / barcode' }}
                    </x-filament::button>
                </div>

                @if ($manualCodeInputVisible)
                    <section class="mt-4 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        <h3 class="m-0 text-base font-semibold text-gray-950 dark:text-white">Cari kode QR / barcode</h3>
                        <p class="mb-4 mt-2 text-sm text-gray-500 dark:text-gray-400">
                            Masukkan kode produk Micro Goldbar atau Small Goldbar yang aktif di katalog.
                        </p>
                        <form wire:submit="scanManual" class="flex flex-col gap-3 sm:flex-row">
                            <input
                                id="barcodeInput"
                                type="text"
                                wire:model="barcodeInput"
                                placeholder="Contoh:q.hrta-dev.com/2qrvUEOX"
                                autocomplete="off"
                                maxlength="191"
                                class="min-w-0 flex-1 rounded-lg border border-gray-300 px-3 py-2.5 text-sm text-gray-950 placeholder:text-gray-400 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-950 dark:text-white"
                            />
                            <x-filament::button type="submit" icon="heroicon-o-magnifying-glass">
                                Cari
                            </x-filament::button>
                        </form>
                        @error('barcodeInput')
                            <p class="buyback-input-error">{{ $message }}</p>
                        @enderror
                    </section>
                @endif
            </section>
        </section>

        <aside class="buyback-verification-aside">
            <section class="buyback-guide-card">
                <h2>Panduan identifikasi</h2>
                <ol>
                    <li>
                        <span class="buyback-guide-icon">▥</span>
                        <span><strong>Siapkan QR code</strong><small>Pastikan QR code pada kemasan emas terlihat jelas dan tidak tertutup.</small></span>
                    </li>
                    <li>
                        <span class="buyback-guide-icon">⌗</span>
                        <span><strong>Gunakan kamera</strong><small>Arahkan QR code ke dalam bingkai. Data akan dicari di sistem.</small></span>
                    </li>
                    <li>
                        <span class="buyback-guide-icon">✓</span>
                        <span><strong>Pemeriksaan dan penyelesaian</strong><small>Setelah semua barang yang ditargetkan dipindai, lakukan pemeriksaan emas sebelum transaksi diselesaikan.</small></span>
                    </li>
                </ol>
            </section>

            <section @class(['buyback-scan-notice', 'is-success' => $barcodeWasRecognized])>
                <span aria-hidden="true">{{ $barcodeWasRecognized ? '✓' : '⛨' }}</span>
                <div>
                    <strong>{{ $barcodeWasRecognized ? 'QR code berhasil diverifikasi' : 'Siap untuk verifikasi QR code' }}</strong>
                    <p>{{ $barcodeWasRecognized ? 'Identitas produk sudah ditemukan. Barang tercatat di transaksi ini.' : 'Identitas produk akan dicari di katalog setelah QR code dipindai.' }}</p>
                </div>
            </section>
        </aside>
    </div>

    @if ($this->scannedItems->isNotEmpty())
        <section class="buyback-scanned-items">
            <div class="buyback-scanned-items-heading">
                <h2>Barang berhasil dipindai</h2>
                <span>{{ $this->scannedItems->count() }} dari {{ $this->transaction->expected_item_count }} barang</span>
            </div>
            <div class="buyback-scanned-items-list">
                @foreach ($this->scannedItems as $item)
                    <article class="buyback-scanned-item">
                        <span class="buyback-item-check">✓</span>
                        <div>
                            <strong>{{ $item->identification_code }}</strong>
                            <small>
                                {{ \App\Models\BuybackTransaction::goldTypeLabel(
                                    $item->goldType?->type_name,
                                    is_numeric($item->weight_snapshot) ? (float) $item->weight_snapshot : null,
                                ) ?? 'Jenis belum ditentukan' }}
                                @if ($item->weight_snapshot !== null)
                                    · {{ rtrim(rtrim(number_format((float) $item->weight_snapshot, 3, ',', '.'), '0'), ',') }} g
                                @endif
                            </small>
                        </div>
                        <span class="buyback-item-status">
                            {{ $item->inspection?->result_status === 'approved' ? 'QC lolos' : ($item->inspection ? 'QC ditolak' : 'Menunggu QC') }}
                        </span>
                        @if (! $item->inspection && auth()->user()?->can('buyback.inspect'))
                            <a
                                class="buyback-item-qc-link"
                                href="{{ \App\Filament\Pages\InspectBuyback::getUrl([
                                    'transaction' => $transactionId,
                                    'item' => $item->getKey(),
                                    ...($scanMode === 'hardware' ? ['scan_mode' => 'hardware'] : []),
                                ]) }}"
                            >
                                <x-filament::icon icon="heroicon-o-clipboard-document-check" class="h-4 w-4" />
                                <span>Periksa QC</span>
                            </a>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <section class="buyback-receipt-summary">
        <h2>Informasi penerimaan</h2>
        <dl>
            <div><dt>Channel</dt><dd>{{ $this->transaction->channel->channel_name }}</dd></div>
            <div><dt>Tanggal</dt><dd>{{ \Illuminate\Support\Carbon::parse($this->transaction->received_date)->translatedFormat('d M Y') }}</dd></div>
            <div><dt>Surat</dt><dd>{{ $this->transaction->letter_number }}</dd></div>
            <div>
                <dt>Target tipe barang</dt>
                <dd>
                    @php
                        $displayTargets = $this->transaction->itemTypeTargets->sortBy(
                            fn ($target): int => match (mb_strtolower(trim($target->goldType?->type_name ?? ''))) {
                                'micro minted' => 0,
                                'minted' => 1,
                                'kilobar' => 2,
                                default => 3,
                            },
                        );
                    @endphp
                    @forelse ($displayTargets as $target)
                        {{ \App\Models\BuybackTransaction::goldTypeLabel(
                            $target->goldType?->type_name,
                            null,
                        ) ?? 'Jenis tidak diketahui' }}: {{ $target->quantity }}@unless ($loop->last), @endunless
                    @empty
                        {{ \App\Models\BuybackTransaction::goldTypeLabel(
                            $this->transaction->goldType?->type_name,
                            null,
                        ) ?? 'Belum ditentukan' }}
                    @endforelse
                </dd>
            </div>
            <div><dt>Jumlah barang</dt><dd>{{ $this->transaction->expected_item_count }} barang</dd></div>
        </dl>
    </section>

    @if ($this->canCompleteTransaction() && $this->transaction->transaction_status !== 'completed' && auth()->user()?->can('buyback.complete'))
        <div class="buyback-completion-actions">
            <x-filament::button
                tag="a"
                color="primary"
                icon="heroicon-o-check-circle"
                href="{{ \App\Filament\Pages\CompleteBuyback::getUrl(['transaction' => $transactionId]) }}"
            >
                Lanjut ke penyelesaian
            </x-filament::button>
        </div>
    @endif

    @vite('resources/js/filament/verify-buyback.js')
</x-filament-panels::page>
