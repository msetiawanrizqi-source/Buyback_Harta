<x-filament-panels::page>
    @php
        $goldTypes = $this->goldTypes();
        $checklists = $this->checklists();
        $inactiveChecklists = $this->inactiveChecklists();
        $matrixColumns = [];
        $matrixOptionsByChecklist = [];

        foreach ($checklists as $checklist) {
            $checklistId = $checklist->getKey();
            $matrixOptionsByChecklist[$checklistId] = $checklist->matrixOptions();

            foreach ($matrixOptionsByChecklist[$checklistId] as $option) {
                if (in_array(mb_strtolower(trim($option['label'])), ['sesuai', 'tidak sesuai'], true)) {
                    continue;
                }

                if (! in_array($option['label'], $matrixColumns, true)) {
                    $matrixColumns[] = $option['label'];
                }
            }
        }
    @endphp

    <div class="manual-checklist-page">
        @if ($goldTypes->isEmpty())
            <x-filament::section icon="heroicon-o-tag" icon-color="warning">
                <x-slot name="heading">
                    Belum ada jenis emas
                </x-slot>
                <x-slot name="description">
                    Tambahkan jenis emas terlebih dahulu sebelum mengelola checklist QC.
                </x-slot>
            </x-filament::section>
        @else
            <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
                <x-slot name="heading">
                    Atur Checklist QC
                </x-slot>
                <x-slot name="description">
                    Atur pertanyaan pemeriksaan, pilihan jawaban, dan tindak lanjut QC.
                </x-slot>

                <div class="manual-checklist-toolbar">
                    <div class="manual-checklist-type-select">
                        <label for="gold-type" class="manual-checklist-field-label">Jenis emas</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select
                                id="gold-type"
                                wire:model.live="selectedGoldTypeId"
                            >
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
                    <x-filament::section icon="heroicon-o-pencil-square" icon-color="info">
                        <x-slot name="heading">
                            {{ $editingChecklistId === null ? 'Pemeriksaan baru' : 'Edit pemeriksaan' }}
                        </x-slot>
                        <x-slot name="description">
                            Atur pertanyaan, pilihan jawaban, dan tindak lanjutnya. Pengaturan ini langsung dipakai petugas saat QC.
                        </x-slot>
                        <x-slot name="headerEnd">
                            <x-filament::button
                                type="button"
                                color="gray"
                                outlined
                                wire:click="cancelForm"
                            >
                                Batal
                            </x-filament::button>
                        </x-slot>

                        <div class="manual-checklist-form-grid">
                            <div class="manual-checklist-field manual-checklist-option-label-field">
                                <label for="checklist-name" class="manual-checklist-field-label">
                                    Nama pemeriksaan <span class="text-danger-600">*</span>
                                </label>
                                <x-filament::input.wrapper>
                                    <x-filament::input
                                        id="checklist-name"
                                        type="text"
                                        wire:model="checklistName"
                                        maxlength="150"
                                        required
                                        autofocus
                                        placeholder="Contoh: Kondisi segel"
                                    />
                                </x-filament::input.wrapper>
                                @error('checklistName')
                                    <p class="manual-checklist-field-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="manual-checklist-field manual-checklist-option-result-field">
                                <label for="checklist-type" class="manual-checklist-field-label">
                                    Jenis jawaban <span class="text-danger-600">*</span>
                                </label>
                                <x-filament::input.wrapper>
                                    <x-filament::input.select id="checklist-type" wire:model.live="inputType">
                                        <option value="number">Angka / hasil ukur</option>
                                        <option value="select">Kuesioner (opsi jawaban)</option>
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                                <p class="manual-checklist-field-hint">
                                    Buat pertanyaan dan atur pilihan jawabannya untuk pemeriksaan QC.
                                </p>
                            </div>

                            <div class="manual-checklist-field">
                                <label for="checklist-description" class="manual-checklist-field-label">
                                    Petunjuk pemeriksaan <span class="manual-checklist-field-hint-inline">(opsional)</span>
                                </label>
                                <x-filament::input.wrapper>
                                    <x-filament::input
                                        id="checklist-description"
                                        type="text"
                                        wire:model="description"
                                        maxlength="255"
                                        placeholder="Jelaskan apa yang perlu diperiksa"
                                    />
                                </x-filament::input.wrapper>
                                @error('description')
                                    <p class="manual-checklist-field-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="manual-checklist-required-weight">
                                <div class="manual-checklist-required-weight-options">
                                    <label for="checklist-required" class="manual-checklist-required">
                                        <x-filament::input.checkbox
                                            id="checklist-required"
                                            wire:model="isRequired"
                                        />
                                        <span>
                                            <span class="manual-checklist-required-title">Wajib diisi</span>
                                            <span class="manual-checklist-required-description">QC tidak dapat disimpan sebelum pemeriksaan ini diisi.</span>
                                        </span>
                                    </label>
                                    @if ($inputType === 'number')
                                        <label for="checklist-weight-percentage-enabled" class="manual-checklist-required">
                                            <x-filament::input.checkbox
                                                id="checklist-weight-percentage-enabled"
                                                wire:model.live="weightPercentageEnabled"
                                            />
                                            <span>
                                                <span class="manual-checklist-required-title">Gunakan persentase</span>
                                                <span class="manual-checklist-required-description">Nonaktifkan agar hasil ukur tidak masuk ke skor bobot QC.</span>
                                            </span>
                                        </label>
                                    @endif
                                </div>
                                @if ($inputType === 'number')
                                    <div class="manual-checklist-field">
                                        <label for="checklist-weight-percentage" class="manual-checklist-field-label">
                                            Persentase (%)
                                            @if ($weightPercentageEnabled)
                                                <span class="text-danger-600">*</span>
                                            @endif
                                        </label>
                                        <input
                                            id="checklist-weight-percentage"
                                            type="number"
                                            wire:model="weightPercentage"
                                            min="0"
                                            max="100"
                                            step="0.01"
                                            inputmode="decimal"
                                            @disabled(! $weightPercentageEnabled)
                                            @required($weightPercentageEnabled)
                                        >
                                        @error('weightPercentage')
                                            <p class="manual-checklist-field-error">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endif
                            </div>
                        </div>

                        @if ($inputType === 'select')
                            <div class="manual-checklist-option-config">
                                <div class="manual-checklist-option-header">
                                    <div>
                                        <h3>Pilihan jawaban</h3>
                                        <p>Atur setiap kondisi yang dapat dipilih dan hasil QC-nya.</p>
                                    </div>
                                    <x-filament::button
                                        type="button"
                                        color="gray"
                                        outlined
                                        size="sm"
                                        icon="heroicon-m-plus"
                                        wire:click="addResponseOption"
                                    >
                                        Tambah pilihan
                                    </x-filament::button>
                                </div>

                                @error('responseOptions')
                                    <p class="manual-checklist-field-error">{{ $message }}</p>
                                @enderror

                                <div class="manual-checklist-option-list">
                                    @foreach ($responseOptions as $index => $option)
                                        <div wire:key="checklist-response-option-{{ $index }}" class="manual-checklist-option-row">
                                            <span class="manual-checklist-option-number">{{ $index + 1 }}</span>
                                            <div class="manual-checklist-field manual-checklist-option-label">
                                                <label for="response-option-label-{{ $index }}" class="manual-checklist-field-label">
                                                    Label pilihan
                                                </label>
                                                <x-filament::input.wrapper>
                                                    <x-filament::input
                                                        id="response-option-label-{{ $index }}"
                                                        type="text"
                                                        wire:model="responseOptions.{{ $index }}.label"
                                                        maxlength="100"
                                                        placeholder="Contoh: Ada dan kondisi baik"
                                                    />
                                                </x-filament::input.wrapper>
                                                @error("responseOptions.{$index}.label")
                                                    <p class="manual-checklist-field-error">{{ $message }}</p>
                                                @enderror
                                            </div>
                                            <div class="manual-checklist-field manual-checklist-option-result">
                                                <label for="response-option-result-{{ $index }}" class="manual-checklist-field-label">
                                                    Hasil pemeriksaan
                                                </label>
                                                <x-filament::input.wrapper>
                                                    <x-filament::input.select
                                                        id="response-option-result-{{ $index }}"
                                                        wire:model.live="responseOptions.{{ $index }}.result"
                                                    >
                                                        <option value="pass">Sesuai</option>
                                                        <option value="fail">Tidak sesuai</option>
                                                    </x-filament::input.select>
                                                </x-filament::input.wrapper>
                                                @error("responseOptions.{$index}.result")
                                                    <p class="manual-checklist-field-error">{{ $message }}</p>
                                                @enderror
                                            </div>
                                            <div class="manual-checklist-field manual-checklist-option-weight">
                                                <label for="response-option-weight-{{ $index }}" class="manual-checklist-field-label">
                                                    Persentase (%)
                                                </label>
                                                <x-filament::input.wrapper>
                                                    <x-filament::input
                                                        id="response-option-weight-{{ $index }}"
                                                        type="number"
                                                        wire:model="responseOptions.{{ $index }}.weight_percentage"
                                                        min="0"
                                                        max="100"
                                                        step="0.01"
                                                        inputmode="decimal"
                                                        required
                                                    />
                                                </x-filament::input.wrapper>
                                                @error("responseOptions.{$index}.weight_percentage")
                                                    <p class="manual-checklist-field-error">{{ $message }}</p>
                                                @enderror
                                            </div>
                                            @if (($option['result'] ?? 'fail') === 'fail')
                                                <div class="manual-checklist-option-reason">
                                                    <label for="response-option-requires-note-{{ $index }}" class="manual-checklist-required">
                                                        <x-filament::input.checkbox
                                                            id="response-option-requires-note-{{ $index }}"
                                                            wire:model.live="responseOptions.{{ $index }}.requires_note"
                                                        />
                                                        <span>
                                                            <span class="manual-checklist-required-title">Wajibkan alasan</span>
                                                            <span class="manual-checklist-required-description">Minta penjelasan jika opsi ini dipilih.</span>
                                                        </span>
                                                    </label>

                                                    @if ($option['requires_note'] ?? false)
                                                        <div class="manual-checklist-field">
                                                            <label for="response-option-note-label-{{ $index }}" class="manual-checklist-field-label">
                                                                Label alasan <span class="text-danger-600">*</span>
                                                            </label>
                                                            <x-filament::input.wrapper>
                                                                <x-filament::input
                                                                    id="response-option-note-label-{{ $index }}"
                                                                    type="text"
                                                                    wire:model="responseOptions.{{ $index }}.note_label"
                                                                    maxlength="100"
                                                                    required
                                                                    placeholder="Contoh: Alasan kerusakan"
                                                                />
                                                            </x-filament::input.wrapper>
                                                            @error("responseOptions.{$index}.note_label")
                                                                <p class="manual-checklist-field-error">{{ $message }}</p>
                                                            @enderror
                                                        </div>
                                                    @endif
                                                </div>
                                            @endif
                                            @if (count($responseOptions) > 2)
                                                <x-filament::icon-button
                                                    type="button"
                                                    color="danger"
                                                    icon="heroicon-m-trash"
                                                    label="Hapus pilihan {{ $index + 1 }}"
                                                    class="manual-checklist-option-remove"
                                                    wire:click="removeResponseOption({{ $index }})"
                                                />
                                            @endif
                                        </div>
                                    @endforeach
                                </div>

                            </div>
                        @endif

                        <div class="manual-checklist-form-footer">
                            <x-filament::button
                                type="submit"
                                icon="heroicon-m-check"
                            >
                                {{ $editingChecklistId === null ? 'Tambah ke checklist' : 'Simpan perubahan' }}
                            </x-filament::button>
                        </div>
                    </x-filament::section>
                </form>
            @endif

            <x-filament::section icon="heroicon-o-list-bullet" icon-color="gray">
                <x-slot name="heading">
                    Pemeriksaan aktif
                </x-slot>
                <x-slot name="description">
                    Setiap baris adalah kriteria QC dan kolom menunjukkan kondisi jawaban yang tersedia.
                </x-slot>
                <x-slot name="headerEnd">
                    <x-filament::badge color="gray">
                        {{ $checklists->count() }} pemeriksaan
                    </x-filament::badge>
                </x-slot>

                @error('inactiveChecklists')
                    <div class="manual-checklist-error" role="alert">{{ $message }}</div>
                @enderror

                @if ($checklists->isEmpty())
                    <div class="manual-checklist-empty">
                        <x-filament::icon icon="heroicon-o-clipboard-document-list" class="manual-checklist-empty-icon" />
                        <p class="manual-checklist-empty-title">Belum ada pemeriksaan aktif</p>
                        <p class="manual-checklist-empty-description">Buat pemeriksaan untuk menambahkannya ke alur QC.</p>
                    </div>
                @else
                    <div class="manual-checklist-matrix-wrap">
                        <table class="manual-checklist-matrix">
                            <thead>
                                <tr>
                                    <th>Nama item</th>
                                    @foreach ($matrixColumns as $column)
                                        <th>{{ $column }}</th>
                                    @endforeach
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                        @foreach ($checklists as $index => $checklist)
                            @php
                                $checklistId = $checklist->getKey();
                                $checklistOptions = $matrixOptionsByChecklist[$checklistId];
                            @endphp
                            <tr wire:key="active-checklist-{{ $checklistId }}">
                                <th scope="row">
                                    <strong>{{ $checklist->checklist_name }}</strong>
                                    @if ($checklist->description)
                                        <small>{{ $checklist->description }}</small>
                                    @endif
                                    @if ($checklist->input_type !== 'number')
                                        <small>{{ $checklist->input_type === 'select' ? 'Kuesioner' : 'Kondisi' }}</small>
                                    @endif
                                    @if ($checklist->inspection_details_count > 0)
                                        <small>Sudah digunakan pada hasil pemeriksaan; tidak dapat dihapus.</small>
                                    @endif
                                </th>
                                @foreach ($matrixColumns as $column)
                                    @php
                                        $option = collect($checklistOptions)->firstWhere('label', $column);
                                    @endphp
                                    <td>
                                        @if ($option)
                                            <span class="manual-checklist-matrix-result {{ $option['result'] === 'fail' ? 'is-fail' : 'is-pass' }}">
                                                {{ $option['result'] === 'fail' ? 'Tidak sesuai' : 'Sesuai' }}
                                            </span>
                                            @if ($option['requires_note'])
                                                <small>{{ $option['note_label'] }}</small>
                                            @endif
                                        @else
                                            <span class="manual-checklist-matrix-empty">—</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td>{{ $checklist->is_required ? 'Wajib' : 'Opsional' }}</td>
                                <td>
                                    <div class="manual-checklist-row-actions">
                                        <x-filament::button
                                            type="button"
                                            color="gray"
                                            outlined
                                            size="sm"
                                            icon="heroicon-m-pencil-square"
                                            wire:click="editChecklist({{ $checklistId }})"
                                        >
                                            Edit
                                        </x-filament::button>
                                        <x-filament::button
                                            type="button"
                                            color="danger"
                                            outlined
                                            size="sm"
                                            icon="heroicon-m-no-symbol"
                                            x-on:click="confirmChecklistDeactivation($wire, {{ $checklistId }})"
                                        >
                                            Nonaktifkan
                                        </x-filament::button>
                                        @if ($checklist->inspection_details_count === 0)
                                            <x-filament::button
                                                type="button"
                                                color="danger"
                                                outlined
                                                size="sm"
                                                icon="heroicon-m-trash"
                                                x-on:click="confirmChecklistDelete($wire, {{ $checklistId }})"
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

            @if ($inactiveChecklists->isNotEmpty())
                <x-filament::section
                    collapsible
                    collapsed
                    icon="heroicon-o-archive-box"
                    icon-color="gray"
                >
                    <x-slot name="heading">
                        Pemeriksaan nonaktif
                    </x-slot>
                    <x-slot name="description">
                        Checklist ini tidak muncul di QC. Riwayat yang sudah tersimpan tetap aman.
                    </x-slot>
                    <x-slot name="headerEnd">
                        <x-filament::badge color="gray">
                            {{ $inactiveChecklists->count() }} nonaktif
                        </x-filament::badge>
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
                                        <x-filament::badge color="gray">
                                            {{ match ($checklist->input_type) { 'number' => 'Angka', 'select' => 'Kuesioner', default => 'Jawaban lama' } }}
                                        </x-filament::badge>
                                        <x-filament::badge :color="$checklist->is_required ? 'warning' : 'gray'">
                                            {{ $checklist->is_required ? 'Wajib' : 'Opsional' }}
                                        </x-filament::badge>
                                    </div>
                                    @if ($checklist->description)
                                        <p class="manual-checklist-row-description">{{ $checklist->description }}</p>
                                    @endif
                                    @if ($checklist->inspection_details_count > 0)
                                        <p class="manual-checklist-row-description">
                                            Sudah digunakan pada hasil pemeriksaan; tidak dapat dihapus.
                                        </p>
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
                                    @if ($checklist->inspection_details_count === 0)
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
