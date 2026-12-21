<x-filament-panels::page>
    @php
        $goldTypes = $this->goldTypes();
        $checklists = $this->checklists();
        $inactiveChecklists = $this->inactiveChecklists();
    @endphp

    <div class="manual-checklist-page space-y-6">
        @if ($goldTypes->isEmpty())
            <x-filament::section icon="heroicon-o-tag" icon-color="warning">
                <x-slot name="heading">Belum ada jenis emas</x-slot>
                <x-slot name="description">Tambahkan jenis emas sebelum mengelola checklist QC.</x-slot>
            </x-filament::section>
        @else
            <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
                <x-slot name="heading">Checklist Pemeriksaan</x-slot>
                <x-slot name="description">Atur item, bobot, skala, dan kondisi penilaian per jenis emas.</x-slot>

                <div class="manual-checklist-toolbar">
                    <div class="manual-checklist-type-select">
                        <label for="gold-type" class="manual-checklist-field-label">Jenis emas</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="gold-type" wire:model.live="selectedGoldTypeId">
                                @foreach ($goldTypes as $goldType)
                                    <option value="{{ $goldType->getKey() }}">
                                        {{ \App\Models\BuybackTransaction::goldTypeLabel($goldType->type_name, null) }}
                                        {{ $goldType->status === 'active' ? '(Aktif)' : '(Nonaktif)' }}
                                    </option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        @error('selectedGoldTypeId')
                            <p class="manual-checklist-field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <x-filament::button
                        type="button"
                        :disabled="$goldTypes->firstWhere('gold_type_id', $this->selectedGoldTypeId)?->status !== 'active'"
                        wire:click="startCreating"
                        icon="heroicon-m-plus"
                    >
                        Buat pemeriksaan
                    </x-filament::button>
                </div>
            </x-filament::section>

            @if ($formOpen)
                <form wire:submit="saveChecklist">
                    @php
                        $editingChecklist = $editingChecklistId === null
                            ? null
                            : $checklists->firstWhere('checklist_id', $editingChecklistId)
                                ?? $inactiveChecklists->firstWhere('checklist_id', $editingChecklistId);
                        $isWeightChecklist = mb_strtolower(trim($checklistName)) === 'berat emas';
                    @endphp

                    <x-filament::section icon="heroicon-o-pencil-square" icon-color="info">
                        <x-slot name="heading">{{ $editingChecklistId === null ? 'Item pemeriksaan baru' : 'Edit item pemeriksaan' }}</x-slot>
                        <x-slot name="description">
                            Perubahan master berlaku untuk transaksi baru; hasil QC lama tetap menggunakan snapshot.
                        </x-slot>
                        <x-slot name="headerEnd">
                            <x-filament::button type="button" color="gray" outlined wire:click="cancelForm">
                                Batal
                            </x-filament::button>
                        </x-slot>

                        <section class="manual-checklist-form-block" aria-labelledby="checklist-info-heading">
                            <header class="manual-checklist-form-block-header">
                                <div>
                                    <h3 id="checklist-info-heading">Bagian 1 · Informasi &amp; Bobot Item</h3>
                                    <p>
                                        @if ($isWeightChecklist)
                                            Atur bobot dan petunjuk; berat aktual akan dinilai dari selisih terhadap berat standar sistem.
                                        @else
                                            Atur nama, petunjuk, kewajiban, dan kontribusi item ke skor QC.
                                        @endif
                                    </p>
                                </div>
                                <div class="manual-checklist-master-status">
                                    <span class="manual-checklist-field-label">Status master</span>
                                    <x-filament::badge :color="$editingChecklist?->status === 'inactive' ? 'gray' : 'success'">
                                        {{ $editingChecklist?->status === 'inactive' ? 'Nonaktif' : 'Aktif' }}
                                    </x-filament::badge>
                                </div>
                            </header>

                            <div class="manual-checklist-item-fields">
                                <label class="manual-checklist-field">
                                    <span class="manual-checklist-field-label">Nama item <span class="text-danger-600">*</span></span>
                                    <x-filament::input.wrapper>
                                        <x-filament::input
                                            type="text"
                                            wire:model.live="checklistName"
                                            maxlength="150"
                                            required
                                            placeholder="Contoh: Kondisi segel"
                                            :readonly="$editingChecklist?->isGoldWeightChecklist()"
                                        />
                                    </x-filament::input.wrapper>
                                    @error('checklistName')
                                        <span class="manual-checklist-field-error">{{ $message }}</span>
                                    @enderror
                                </label>

                                @if ($isWeightChecklist)
                                    <div class="manual-checklist-field">
                                        <span class="manual-checklist-field-label">Jenis input</span>
                                        <x-filament::badge color="info" class="manual-checklist-input-type-badge">Toleransi selisih berat</x-filament::badge>
                                    </div>
                                @else
                                    <label class="manual-checklist-field">
                                        <span class="manual-checklist-field-label">Jenis input</span>
                                        <x-filament::input.wrapper>
                                            <x-filament::input.select wire:model.live="inputType">
                                                <option value="number">Angka / hasil ukur</option>
                                                <option value="select">Kondisi / skala</option>
                                            </x-filament::input.select>
                                        </x-filament::input.wrapper>
                                    </label>
                                @endif

                                <label class="manual-checklist-field manual-checklist-field-full">
                                    <span class="manual-checklist-field-label">Petunjuk pemeriksaan <span class="text-gray-500">(opsional)</span></span>
                                    <x-filament::input.wrapper>
                                        <x-filament::input
                                            type="text"
                                            wire:model="description"
                                            maxlength="255"
                                            placeholder="Petunjuk singkat untuk pemeriksa"
                                        />
                                    </x-filament::input.wrapper>
                                    @error('description')
                                        <span class="manual-checklist-field-error">{{ $message }}</span>
                                    @enderror
                                </label>
                            </div>

                            <div class="manual-checklist-required-weight">
                                <div class="manual-checklist-required-weight-options">
                                    <label class="manual-checklist-required">
                                        <x-filament::input.checkbox wire:model="isRequired" />
                                        <span>
                                            <span class="manual-checklist-required-title">Wajib diisi</span>
                                            <span class="manual-checklist-required-description">QC menunggu item ini sebelum disimpan.</span>
                                        </span>
                                    </label>
                                    <label class="manual-checklist-required">
                                        <x-filament::input.checkbox wire:model.live="weightPercentageEnabled" />
                                        <span>
                                            <span class="manual-checklist-required-title">Masukkan ke skor</span>
                                            <span class="manual-checklist-required-description">Total bobot item aktif perlu 100%.</span>
                                        </span>
                                    </label>
                                </div>

                                <label class="manual-checklist-field">
                                    <span class="manual-checklist-field-label">Bobot item (%)</span>
                                    <x-filament::input.wrapper>
                                        <x-filament::input
                                            id="checklist-weight-percentage"
                                            type="number"
                                            wire:model="weightPercentage"
                                            min="0"
                                            max="100"
                                            step="0.01"
                                            inputmode="decimal"
                                            :disabled="! $weightPercentageEnabled"
                                            :required="$weightPercentageEnabled"
                                        />
                                    </x-filament::input.wrapper>
                                    @error('weightPercentage')
                                        <span class="manual-checklist-field-error">{{ $message }}</span>
                                    @enderror
                                </label>
                            </div>
                        </section>

                        <section class="manual-checklist-form-block manual-checklist-scale-block" aria-labelledby="checklist-scale-heading">
                            <div class="manual-checklist-option-header">
                                <div>
                                    <h3 id="checklist-scale-heading">
                                        @if ($isWeightChecklist)
                                            Bagian 2 · Master Toleransi Selisih Berat Emas
                                        @else
                                            Bagian 2 · Skala Penilaian
                                        @endif
                                    </h3>
                                    <p>
                                        @if ($isWeightChecklist)
                                            Tentukan rentang selisih inklusif, persentase nilai, dan status toleransi untuk setiap level.
                                        @else
                                            Atur nilai, persentase, dan kondisi untuk setiap level.
                                        @endif
                                    </p>
                                </div>
                                <x-filament::button
                                    type="button"
                                    color="gray"
                                    outlined
                                    size="sm"
                                    icon="heroicon-m-plus"
                                    wire:click="addScaleOption"
                                    :disabled="count($scaleOptions) >= 10"
                                >
                                    Tambah level
                                </x-filament::button>
                            </div>

                            @error('scaleOptions')
                                <p class="manual-checklist-field-error">{{ $message }}</p>
                            @enderror

                            <div class="manual-checklist-scale-table-wrap">
                                <table class="manual-checklist-scale-table {{ $isWeightChecklist ? 'manual-checklist-scale-table-weight' : '' }}">
                                    <thead>
                                        <tr>
                                            <th scope="col">Nilai skala</th>
                                            @if ($isWeightChecklist)
                                                <th scope="col">Selisih minimum (g)</th>
                                                <th scope="col">Selisih maksimum (g)</th>
                                            @endif
                                            <th scope="col">Persentase (%)</th>
                                            <th scope="col">Deskripsi kondisi</th>
                                            <th scope="col"><span class="sr-only">Aksi</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($scaleOptions as $index => $option)
                                            <tr wire:key="checklist-scale-option-{{ $index }}">
                                                <td>
                                                    <label class="manual-checklist-field manual-checklist-scale-field">
                                                        <span class="sr-only">Nilai skala level {{ $index + 1 }}</span>
                                                        <x-filament::input.wrapper>
                                                            <x-filament::input
                                                                type="number"
                                                                wire:model="scaleOptions.{{ $index }}.value"
                                                                min="1"
                                                                max="100"
                                                                step="1"
                                                            />
                                                        </x-filament::input.wrapper>
                                                        @error("scaleOptions.{$index}.value")
                                                            <span class="manual-checklist-field-error">{{ $message }}</span>
                                                        @enderror
                                                    </label>
                                                </td>
                                                @if ($isWeightChecklist)
                                                    <td>
                                                        <label class="manual-checklist-field manual-checklist-scale-field">
                                                            <span class="sr-only">Selisih minimum skala {{ $option['value'] }}</span>
                                                            <x-filament::input.wrapper>
                                                                <x-filament::input
                                                                    type="number"
                                                                    wire:model="scaleOptions.{{ $index }}.minimum_difference"
                                                                    min="0"
                                                                    max="999999999.999"
                                                                    step="0.001"
                                                                    inputmode="decimal"
                                                                    placeholder="0.000"
                                                                    required
                                                                />
                                                            </x-filament::input.wrapper>
                                                            @error("scaleOptions.{$index}.minimum_difference")
                                                                <span class="manual-checklist-field-error">{{ $message }}</span>
                                                            @enderror
                                                        </label>
                                                    </td>
                                                    <td>
                                                        <label class="manual-checklist-field manual-checklist-scale-field">
                                                            <span class="sr-only">Selisih maksimum skala {{ $option['value'] }}</span>
                                                            <x-filament::input.wrapper>
                                                                <x-filament::input
                                                                    type="number"
                                                                    wire:model="scaleOptions.{{ $index }}.maximum_difference"
                                                                    min="0"
                                                                    max="999999999.999"
                                                                    step="0.001"
                                                                    inputmode="decimal"
                                                                    placeholder="0.000"
                                                                    required
                                                                />
                                                            </x-filament::input.wrapper>
                                                            @error("scaleOptions.{$index}.maximum_difference")
                                                                <span class="manual-checklist-field-error">{{ $message }}</span>
                                                            @enderror
                                                        </label>
                                                    </td>
                                                @endif
                                                <td>
                                                    <label class="manual-checklist-field manual-checklist-scale-field">
                                                        <span class="sr-only">Persentase nilai level {{ $index + 1 }}</span>
                                                        <x-filament::input.wrapper>
                                                            <x-filament::input
                                                                type="number"
                                                                wire:model="scaleOptions.{{ $index }}.percentage"
                                                                min="0"
                                                                max="100"
                                                                step="0.01"
                                                                placeholder="0.00"
                                                            />
                                                        </x-filament::input.wrapper>
                                                        @error("scaleOptions.{$index}.percentage")
                                                            <span class="manual-checklist-field-error">{{ $message }}</span>
                                                        @enderror
                                                    </label>
                                                </td>
                                                <td>
                                                    <label class="manual-checklist-field manual-checklist-scale-field">
                                                        <span class="sr-only">Deskripsi kondisi level {{ $index + 1 }}</span>
                                                        <x-filament::input.wrapper>
                                                            <x-filament::input
                                                                type="text"
                                                                wire:model="scaleOptions.{{ $index }}.description"
                                                                maxlength="255"
                                                                required
                                                                placeholder="Contoh: Segel utuh dan sesuai standar"
                                                            />
                                                        </x-filament::input.wrapper>
                                                        @error("scaleOptions.{$index}.description")
                                                            <span class="manual-checklist-field-error">{{ $message }}</span>
                                                        @enderror
                                                    </label>
                                                </td>
                                                <td>
                                                    @if (count($scaleOptions) > 2)
                                                        <x-filament::icon-button
                                                            type="button"
                                                            color="danger"
                                                            icon="heroicon-m-trash"
                                                            label="Hapus level {{ $index + 1 }}"
                                                            wire:click="removeScaleOption({{ $index }})"
                                                        />
                                                    @endif
                                                </td>
                                            </tr>
                                            @if ($isWeightChecklist)
                                                @error("scaleOptionsRangeOverlap.{$index}")
                                                    <tr class="manual-checklist-scale-error-row">
                                                        <td colspan="6">
                                                            <p class="manual-checklist-field-error" role="alert">{{ $message }}</p>
                                                        </td>
                                                    </tr>
                                                @enderror
                                            @endif
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <div class="manual-checklist-form-footer">
                            <x-filament::button type="submit" icon="heroicon-m-check">
                                {{ $editingChecklistId === null ? 'Simpan item' : 'Simpan perubahan' }}
                            </x-filament::button>
                        </div>
                    </x-filament::section>
                </form>
            @endif

            <x-filament::section icon="heroicon-o-list-bullet" icon-color="gray">
                <x-slot name="heading">Pemeriksaan aktif</x-slot>
                <x-slot name="description">Skor setiap item dihitung dari bobot dikali persentase level terpilih.</x-slot>
                <x-slot name="headerEnd">
                    <x-filament::badge color="gray">{{ $checklists->count() }} item</x-filament::badge>
                </x-slot>

                @error('inactiveChecklists')
                    <div class="manual-checklist-error" role="alert">{{ $message }}</div>
                @enderror

                @if ($checklists->isEmpty())
                    <div class="manual-checklist-empty">
                        <p class="manual-checklist-empty-title">Belum ada item aktif</p>
                        <p class="manual-checklist-empty-description">Tambahkan item pemeriksaan untuk menggunakannya pada QC.</p>
                    </div>
                @else
                    <div
                        class="manual-checklist-sortable"
                        x-data="{ status: '' }"
                        x-on:checklist-sort-status="status = $event.detail"
                        x-on:dragover.prevent="window.checklistSorter.dragOver($event, $el)"
                        x-on:drop.prevent="window.checklistSorter.drop($wire, $el)"
                        x-on:dragend.window="window.checklistSorter.cancelDrag($el)"
                    >
                        <div class="manual-checklist-matrix-wrap">
                            <table class="manual-checklist-matrix">
                                <thead>
                                    <tr>
                                        <th scope="col">Nama item</th>
                                        <th scope="col">Bobot</th>
                                        <th scope="col">Skala dan kondisi</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                @foreach ($checklists as $checklist)
                                    <tr
                                        wire:key="active-checklist-{{ $checklist->getKey() }}"
                                        data-checklist-sort-id="{{ $checklist->getKey() }}"
                                    >
                                        <th scope="row">
                                            <div class="manual-checklist-item-title">
                                                <button
                                                    type="button"
                                                    class="manual-checklist-drag-handle"
                                                    draggable="true"
                                                    aria-label="Seret untuk mengubah urutan"
                                                    title="Seret untuk mengubah urutan"
                                                    x-on:dragstart="window.checklistSorter.startDrag($event, $el.closest('tr'), $el.closest('.manual-checklist-sortable'))"
                                                >⋮⋮</button>
                                                <span>
                                                    <strong>{{ $checklist->checklist_name }}</strong>
                                                    @if ($checklist->description)
                                                        <small>{{ $checklist->description }}</small>
                                                    @endif
                                                    @if (! $checklist->canBeDeleted())
                                                        <small>Sudah digunakan; item tidak dapat dihapus.</small>
                                                    @endif
                                                </span>
                                            </div>
                                        </th>
                                        <td>
                                            <span class="manual-checklist-weight-value">
                                                {{ is_numeric($checklist->weight_percentage) ? rtrim(rtrim(number_format((float) $checklist->weight_percentage, 2, ',', '.'), '0'), ',').'%' : 'Tidak masuk skor' }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="manual-checklist-active-scales">
                                                @foreach ($checklist->scaleOptionsForScoring() as $option)
                                                    <div class="manual-checklist-active-scale">
                                                        <span class="manual-checklist-active-scale-number" aria-label="Level {{ $option['value'] }}">
                                                            {{ $option['value'] }}
                                                        </span>
                                                        <span class="manual-checklist-active-scale-percentage">
                                                            {{ rtrim(rtrim(number_format((float) $option['percentage'], 2, ',', '.'), '0'), ',') }}%
                                                        </span>
                                                        <span class="manual-checklist-active-scale-description">{{ $option['description'] }}</span>
                                                        @if ($checklist->hasWeightToleranceOptions())
                                                            <small>
                                                                {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $option['minimum_difference']) }}
                                                                – {{ \App\Filament\Widgets\WeightDiscrepancies::formatWeight((float) $option['maximum_difference']) }} g
                                                            </small>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        </td>
                                        <td>
                                            <x-filament::badge :color="$checklist->is_required ? 'warning' : 'gray'">
                                                {{ $checklist->is_required ? 'Wajib' : 'Opsional' }}
                                            </x-filament::badge>
                                        </td>
                                        <td>
                                            <div class="manual-checklist-row-actions">
                                                <x-filament::button
                                                    type="button"
                                                    color="gray"
                                                    outlined
                                                    size="sm"
                                                    icon="heroicon-m-pencil-square"
                                                    wire:click="editChecklist({{ $checklist->getKey() }})"
                                                >
                                                    Edit
                                                </x-filament::button>
                                                <x-filament::button
                                                    type="button"
                                                    color="danger"
                                                    outlined
                                                    size="sm"
                                                    icon="heroicon-m-no-symbol"
                                                    x-on:click="confirmChecklistDeactivation($wire, {{ $checklist->getKey() }})"
                                                >
                                                    Nonaktifkan
                                                </x-filament::button>
                                                @if ($checklist->canBeDeleted())
                                                    <x-filament::button
                                                        type="button"
                                                        color="danger"
                                                        outlined
                                                        size="sm"
                                                        icon="heroicon-m-trash"
                                                        x-on:click="confirmChecklistDelete($wire, {{ $checklist->getKey() }})"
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
                        <p
                            class="manual-checklist-sort-status"
                            role="status"
                            aria-live="polite"
                            x-show="status !== ''"
                            x-text="status"
                        ></p>
                    </div>
                @endif
            </x-filament::section>

            @if ($inactiveChecklists->isNotEmpty())
                <x-filament::section collapsible collapsed icon="heroicon-o-archive-box" icon-color="gray">
                    <x-slot name="heading">Pemeriksaan nonaktif</x-slot>
                    <x-slot name="description">Tidak dipakai pada QC baru; histori transaksi tetap tersimpan.</x-slot>
                    <x-slot name="headerEnd">
                        <x-filament::badge color="gray">{{ $inactiveChecklists->count() }} nonaktif</x-filament::badge>
                    </x-slot>

                    <div class="manual-checklist-list manual-checklist-list-inactive">
                        @foreach ($inactiveChecklists as $checklist)
                            <article wire:key="inactive-checklist-{{ $checklist->getKey() }}" class="manual-checklist-row">
                                <span class="manual-checklist-order">
                                    <x-filament::icon icon="heroicon-m-minus" class="h-4 w-4" />
                                </span>
                                <div class="manual-checklist-row-content">
                                    <div class="manual-checklist-row-heading">
                                        <h3>{{ $checklist->checklist_name }}</h3>
                                        <x-filament::badge color="gray">Nonaktif</x-filament::badge>
                                        <x-filament::badge :color="$checklist->is_required ? 'warning' : 'gray'">
                                            {{ $checklist->is_required ? 'Wajib' : 'Opsional' }}
                                        </x-filament::badge>
                                    </div>
                                    @if ($checklist->description)
                                        <p class="manual-checklist-row-description">{{ $checklist->description }}</p>
                                    @endif
                                    @if (! $checklist->canBeDeleted())
                                        <p class="manual-checklist-row-description">Sudah digunakan; item tidak dapat dihapus.</p>
                                    @endif
                                </div>
                                <div class="manual-checklist-row-actions">
                                    <x-filament::button
                                        type="button"
                                        color="gray"
                                        outlined
                                        size="sm"
                                        icon="heroicon-m-pencil-square"
                                        wire:click="editChecklist({{ $checklist->getKey() }})"
                                    >
                                        Edit
                                    </x-filament::button>
                                    <x-filament::button
                                        type="button"
                                        color="gray"
                                        outlined
                                        size="sm"
                                        icon="heroicon-m-arrow-path"
                                        wire:click="reactivateChecklist({{ $checklist->getKey() }})"
                                    >
                                        Aktifkan kembali
                                    </x-filament::button>
                                    @if ($checklist->canBeDeleted())
                                        <x-filament::button
                                            type="button"
                                            color="danger"
                                            outlined
                                            size="sm"
                                            icon="heroicon-m-trash"
                                            x-on:click="confirmChecklistDelete($wire, {{ $checklist->getKey() }})"
                                        >
                                            Hapus
                                        </x-filament::button>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </x-filament::section>
            @endif
        @endif
    </div>
</x-filament-panels::page>
