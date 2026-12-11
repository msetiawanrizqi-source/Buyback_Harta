<x-filament-panels::page>
    @php($recommendations = $this->recommendations())

    <div class="manual-checklist-page">
        <x-filament::section icon="heroicon-o-chat-bubble-left-right" icon-color="primary">
            <x-slot name="heading">
                Master Rekomendasi QC
            </x-slot>
            <x-slot name="description">
                Atur catatan otomatis berdasarkan hasil bobot QC dalam rentang yang ditentukan.
            </x-slot>
            <x-slot name="headerEnd">
                <x-filament::button
                    type="button"
                    icon="heroicon-m-plus"
                    wire:click="startCreating"
                >
                    Buat rekomendasi
                </x-filament::button>
            </x-slot>
        </x-filament::section>

        @if ($formOpen)
            <form wire:submit="saveRecommendation">
                <x-filament::section icon="heroicon-o-pencil-square" icon-color="info">
                    <x-slot name="heading">
                        {{ $editingRecommendationId === null ? 'Rekomendasi baru' : 'Edit rekomendasi' }}
                    </x-slot>
                    <x-slot name="headerEnd">
                        <x-filament::button type="button" color="gray" outlined wire:click="cancelForm">
                            Batal
                        </x-filament::button>
                    </x-slot>

                    <div class="manual-checklist-form-grid">
                        <div class="manual-checklist-field">
                            <label for="recommendation-minimum" class="manual-checklist-field-label">Bobot minimum (%)</label>
                            <x-filament::input.wrapper>
                                <x-filament::input
                                    id="recommendation-minimum"
                                    type="number"
                                    wire:model="minimumScore"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    required
                                />
                            </x-filament::input.wrapper>
                            @error('minimumScore')
                                <p class="manual-checklist-field-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="manual-checklist-field">
                            <label for="recommendation-maximum" class="manual-checklist-field-label">Bobot maksimum (%)</label>
                            <x-filament::input.wrapper>
                                <x-filament::input
                                    id="recommendation-maximum"
                                    type="number"
                                    wire:model="maximumScore"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    required
                                />
                            </x-filament::input.wrapper>
                            @error('maximumScore')
                                <p class="manual-checklist-field-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <label class="manual-checklist-required">
                            <x-filament::input.checkbox wire:model="isActive" />
                            <span>
                                <span class="manual-checklist-required-title">Aktif</span>
                                <span class="manual-checklist-required-description">Aturan aktif digunakan untuk mencocokkan hasil QC.</span>
                            </span>
                        </label>

                        <div class="manual-checklist-field manual-checklist-option-label-field">
                            <label for="recommendation-text" class="manual-checklist-field-label">Catatan rekomendasi</label>
                            <x-filament::input.wrapper>
                                <textarea
                                    id="recommendation-text"
                                    wire:model="recommendationText"
                                    rows="4"
                                    maxlength="1000"
                                    required
                                    placeholder="Tuliskan rekomendasi yang ditampilkan pada konfirmasi QC"
                                    class="fi-input block w-full border-none bg-white/0 px-3 py-1.5 text-base text-gray-950 outline-none transition duration-75 placeholder:text-gray-400 focus:ring-0 dark:text-white dark:placeholder:text-gray-500 sm:text-sm sm:leading-6"
                                ></textarea>
                            </x-filament::input.wrapper>
                            @error('recommendationText')
                                <p class="manual-checklist-field-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="manual-checklist-form-footer">
                        <x-filament::button type="submit" icon="heroicon-m-check">
                            {{ $editingRecommendationId === null ? 'Tambah rekomendasi' : 'Simpan perubahan' }}
                        </x-filament::button>
                    </div>
                </x-filament::section>
            </form>
        @endif

        <x-filament::section icon="heroicon-o-list-bullet" icon-color="gray">
            <x-slot name="heading">
                Aturan rekomendasi
            </x-slot>
            <x-slot name="headerEnd">
                <x-filament::badge color="gray">{{ $recommendations->count() }} aturan</x-filament::badge>
            </x-slot>

            @if ($recommendations->isEmpty())
                <div class="manual-checklist-empty">
                    <p class="manual-checklist-empty-title">Belum ada aturan rekomendasi</p>
                    <p class="manual-checklist-empty-description">Tambahkan rentang bobot dan catatan yang akan ditampilkan saat QC.</p>
                </div>
            @else
                <div class="manual-checklist-matrix-wrap">
                    <table class="manual-checklist-matrix">
                        <thead>
                            <tr>
                                <th>Rentang bobot (minimum – maksimum)</th>
                                <th>Catatan rekomendasi</th>
                                <th>Status</th>
                                <th>Penggunaan data</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recommendations as $recommendation)
                                <tr wire:key="qc-recommendation-{{ $recommendation->getKey() }}">
                                    <td>
                                        {{ rtrim(rtrim(number_format((float) $recommendation->minimum_score, 2, ',', '.'), '0'), ',') }}% –
                                        {{ rtrim(rtrim(number_format((float) $recommendation->maximum_score, 2, ',', '.'), '0'), ',') }}%
                                    </td>
                                    <td>{{ $recommendation->recommendation_text }}</td>
                                    <td>{{ $recommendation->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                                    <td>
                                        {{ $recommendation->inspections_count > 0
                                            ? 'Sudah digunakan; tidak dapat dihapus.'
                                            : 'Belum digunakan' }}
                                    </td>
                                    <td>
                                        <div class="manual-checklist-row-actions">
                                            <x-filament::button
                                                type="button"
                                                color="gray"
                                                outlined
                                                size="sm"
                                                icon="heroicon-m-pencil-square"
                                                wire:click="editRecommendation({{ $recommendation->getKey() }})"
                                            >
                                                Edit
                                            </x-filament::button>
                                            @if ($recommendation->inspections_count === 0)
                                                <x-filament::button
                                                    type="button"
                                                    color="danger"
                                                    outlined
                                                    size="sm"
                                                    icon="heroicon-m-trash"
                                                    x-on:click="confirmQcRecommendationDelete($wire, {{ $recommendation->getKey() }})"
                                                >
                                                    Hapus
                                                </x-filament::button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
