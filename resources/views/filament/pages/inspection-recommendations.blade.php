<x-filament-panels::page>
    @php($recommendations = $this->recommendations())

    <div class="manual-checklist-page space-y-6">
        <x-filament::section icon="heroicon-o-chat-bubble-left-right" icon-color="primary">
            <x-slot name="heading">Master Rekomendasi QC</x-slot>
            <x-slot name="description">
                Atur label, rentang skor, warna, dan catatan yang disimpan bersama transaksi baru.
            </x-slot>
            <x-slot name="headerEnd">
                <x-filament::button type="button" icon="heroicon-m-pencil-square" wire:click="startCreating">
                    Atur rekomendasi
                </x-filament::button>
            </x-slot>
        </x-filament::section>

        @if ($formOpen)
            <form wire:submit="saveRecommendation">
                <x-filament::section icon="heroicon-o-adjustments-horizontal" icon-color="info">
                    <x-slot name="heading">Aturan rekomendasi</x-slot>
                    <x-slot name="description">
                        Rentang skor aktif harus mencakup 0–100 tanpa tumpang-tindih atau celah. Edit memperbarui record yang sama.
                    </x-slot>
                    <x-slot name="headerEnd">
                        <x-filament::button type="button" color="gray" outlined wire:click="cancelForm">
                            Batal
                        </x-filament::button>
                    </x-slot>

                    @error('recommendationRules')
                        <div class="manual-checklist-error mb-4" role="alert">{{ $message }}</div>
                    @enderror

                    <div class="space-y-4">
                        @foreach ($recommendationRules as $index => $rule)
                            <fieldset
                                wire:key="qc-recommendation-rule-{{ $rule['recommendation_id'] ?? 'new-'.$index }}"
                                class="rounded-xl border border-gray-200 p-4 dark:border-gray-700"
                            >
                                <legend class="px-2 text-sm font-semibold text-gray-700 dark:text-gray-200">
                                    Aturan {{ $index + 1 }}
                                    @if ($rule['recommendation_id'])
                                        <span class="ml-1 text-xs font-normal text-gray-500">ID {{ $rule['recommendation_id'] }}</span>
                                    @endif
                                </legend>

                                <input
                                    type="hidden"
                                    wire:model="recommendationRules.{{ $index }}.recommendation_id"
                                >

                                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                                    <label class="manual-checklist-field">
                                        <span class="manual-checklist-field-label">Label status</span>
                                        <x-filament::input.wrapper>
                                            <x-filament::input
                                                type="text"
                                                wire:model="recommendationRules.{{ $index }}.recommendation_label"
                                                maxlength="100"
                                                required
                                                placeholder="Contoh: Lolos / Layak"
                                            />
                                        </x-filament::input.wrapper>
                                        @error("recommendationRules.{$index}.recommendation_label")
                                            <span class="manual-checklist-field-error">{{ $message }}</span>
                                        @enderror
                                    </label>

                                    <label class="manual-checklist-field">
                                        <span class="manual-checklist-field-label">Skor minimum (%)</span>
                                        <x-filament::input.wrapper>
                                            <x-filament::input
                                                type="number"
                                                wire:model="recommendationRules.{{ $index }}.minimum_score"
                                                min="0"
                                                max="100"
                                                step="0.01"
                                                required
                                            />
                                        </x-filament::input.wrapper>
                                        @error("recommendationRules.{$index}.minimum_score")
                                            <span class="manual-checklist-field-error">{{ $message }}</span>
                                        @enderror
                                    </label>

                                    <label class="manual-checklist-field">
                                        <span class="manual-checklist-field-label">Skor maksimum inklusif (%)</span>
                                        <x-filament::input.wrapper>
                                            <x-filament::input
                                                type="number"
                                                wire:model="recommendationRules.{{ $index }}.maximum_score"
                                                min="0"
                                                max="100"
                                                step="0.01"
                                                required
                                            />
                                        </x-filament::input.wrapper>
                                        @error("recommendationRules.{$index}.maximum_score")
                                            <span class="manual-checklist-field-error">{{ $message }}</span>
                                        @enderror
                                    </label>

                                    <label class="manual-checklist-field">
                                        <span class="manual-checklist-field-label">Warna status</span>
                                        <x-filament::input.wrapper>
                                            <x-filament::input.select wire:model="recommendationRules.{{ $index }}.color">
                                                @foreach ($this->colorOptions() as $value => $label)
                                                    <option value="{{ $value }}">{{ $label }}</option>
                                                @endforeach
                                            </x-filament::input.select>
                                        </x-filament::input.wrapper>
                                    </label>

                                    <label class="manual-checklist-field md:col-span-2 xl:col-span-3">
                                        <span class="manual-checklist-field-label">Catatan rekomendasi</span>
                                        <x-filament::input.wrapper>
                                            <textarea
                                                wire:model="recommendationRules.{{ $index }}.recommendation_text"
                                                rows="2"
                                                maxlength="1000"
                                                required
                                                class="fi-input block w-full border-none bg-white/0 px-3 py-1.5 text-base text-gray-950 outline-none transition duration-75 placeholder:text-gray-400 focus:ring-0 dark:text-white dark:placeholder:text-gray-500 sm:text-sm sm:leading-6"
                                                placeholder="Catatan yang ditampilkan pada hasil QC"
                                            ></textarea>
                                        </x-filament::input.wrapper>
                                        @error("recommendationRules.{$index}.recommendation_text")
                                            <span class="manual-checklist-field-error">{{ $message }}</span>
                                        @enderror
                                    </label>

                                    <label class="manual-checklist-required">
                                        <x-filament::input.checkbox wire:model="recommendationRules.{{ $index }}.is_active" />
                                        <span>
                                            <span class="manual-checklist-required-title">Aktif</span>
                                            <span class="manual-checklist-required-description">Dipakai untuk transaksi baru.</span>
                                        </span>
                                    </label>
                                </div>

                                @if ($rule['recommendation_id'])
                                    @php($savedRecommendation = $recommendations->firstWhere('recommendation_id', $rule['recommendation_id']))
                                    @if ($savedRecommendation && ! $savedRecommendation->canBeDeleted())
                                        <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                                            Sudah digunakan pada transaksi atau QC; record tidak dapat dihapus.
                                        </p>
                                    @endif
                                @endif

                                <div class="mt-3 flex justify-end">
                                    <x-filament::button
                                        type="button"
                                        color="danger"
                                        outlined
                                        size="sm"
                                        icon="heroicon-m-trash"
                                        wire:click="removeRecommendationRule({{ $index }})"
                                        :disabled="$rule['recommendation_id'] && $recommendations->firstWhere('recommendation_id', $rule['recommendation_id'])?->canBeDeleted() === false"
                                    >
                                        Hapus aturan
                                    </x-filament::button>
                                </div>
                            </fieldset>
                        @endforeach
                    </div>

                    <div class="mt-4 flex flex-wrap justify-between gap-3">
                        <x-filament::button
                            type="button"
                            color="gray"
                            outlined
                            icon="heroicon-m-plus"
                            wire:click="addRecommendationRule"
                        >
                            Tambah aturan
                        </x-filament::button>
                        <x-filament::button type="submit" icon="heroicon-m-check">
                            Simpan aturan
                        </x-filament::button>
                    </div>
                </x-filament::section>
            </form>
        @endif

        <x-filament::section icon="heroicon-o-list-bullet" icon-color="gray">
            <x-slot name="heading">Aturan tersimpan</x-slot>
            <x-slot name="headerEnd">
                <x-filament::badge color="gray">{{ $recommendations->count() }} aturan</x-filament::badge>
            </x-slot>

            @if ($recommendations->isEmpty())
                <div class="manual-checklist-empty">
                    <p class="manual-checklist-empty-title">Belum ada aturan rekomendasi</p>
                    <p class="manual-checklist-empty-description">Atur rentang skor, label, dan catatan QC.</p>
                </div>
            @else
                <div class="manual-checklist-matrix-wrap">
                    <table class="manual-checklist-matrix">
                        <thead>
                            <tr>
                                <th>Rentang skor</th>
                                <th>Label status</th>
                                <th>Catatan</th>
                                <th>Status</th>
                                <th>Penggunaan</th>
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
                                    <td>
                                        <x-filament::badge :color="$recommendation->color ?: 'gray'">
                                            {{ $recommendation->labelForHistory() }}
                                        </x-filament::badge>
                                    </td>
                                    <td>{{ $recommendation->recommendation_text }}</td>
                                    <td>{{ $recommendation->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                                    <td>{{ $recommendation->canBeDeleted() ? 'Belum digunakan' : 'Sudah digunakan; tidak dapat dihapus' }}</td>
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
                                            @if ($recommendation->canBeDeleted())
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
