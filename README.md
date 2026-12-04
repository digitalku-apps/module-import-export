# Module Import & Export

Impor/ekspor data app Digitalku. Spec: `docs/spec/09-operasional.md` §10. Paket: `openspout/openspout`, `barryvdh/laravel-dompdf`.

## Ekspor

- Tombol **Ekspor** (Excel XLSX, CSV, PDF) muncul di setiap tabel yang mengaktifkannya. Isinya sama dengan yang tampil:
  data scope user, pencarian, filter, urutan, kolom yang terlihat.
- Di atas `dk-import-export.queue_threshold` baris (bawaan 2000) ekspor diproses di queue. User mendapat notifikasi
  berisi tautan unduh bertanda tangan, berlaku 24 jam. Setelah itu file dihapus (`dk:import-export:prune`, tiap jam).
- PDF memakai kop surat: logo dokumen (Pengaturan → Branding) + identitas institusi. Maks. `pdf_max_rows` baris.
- Teks yang diawali `= + - @` tidak pernah menjadi rumus (mencegah CSV/Excel injection).

Mengaktifkan ekspor pada tabel (core, tanpa ketergantungan ke modul ini):

```php
protected function exportable(): bool|string
{
    return 'siakad.students.export'; // atau true
}

Column::make('name')->html(fn ($r) => ...)->exportUsing(fn ($value, $record) => $record->name);
Column::make('internal')->notExportable();
```

## Impor

Alur: unduh template (sheet Data + Petunjuk) → unggah XLSX/CSV → pasangkan kolom (otomatis dari judul/alias) →
pratinjau, semua baris divalidasi, error ditandai per sel → jalankan (queue bila lebih dari `import_sync_rows`) →
laporan + file baris gagal (dengan kolom Kesalahan) untuk diperbaiki dan diimpor ulang.
Mode: **tambah baru saja** atau **tambah + perbarui** (berdasarkan kolom kunci).

Bawaan: importer **Pengguna** (`core.users`, kunci `username`; peran dibatasi pada yang boleh diberikan pengimpor).

Importer milik modul/app:

```php
class StudentsImporter extends Importer
{
    public function key(): string { return 'siakad.students'; }
    public function label(): string { return __('siakad::students.title'); }
    public function permission(): ?string { return 'siakad.students.create'; }
    public function keyColumn(): ?string { return 'nim'; }

    public function columns(): array
    {
        return [
            ImportColumn::make('nim')->label('NIM')->required()->rules('string|max:20')->example('2026010001'),
            ImportColumn::make('name')->label('Nama')->required()->aliases(['nama mahasiswa']),
            ImportColumn::make('birth_date')->label('Tanggal lahir')->date()->rules('date'),
        ];
    }

    public function find(array $row): ?Model { return Student::where('nim', $row['nim'])->first(); }
    public function create(array $row): void { Student::create($row); }
    public function update(Model $record, array $row): void { $record->update($row); }
}

// di boot() provider modul:
if (class_exists(ImporterRegistry::class)) {
    app(ImporterRegistry::class)->add(StudentsImporter::class);
}
```

Izin: `import-export.imports.create` (Admin) untuk halaman Alat → Impor & Ekspor, `import-export.imports.view_all`
untuk melihat riwayat semua user. Importer bisa meminta izinnya sendiri.

## Lisensi
AGPL-3.0-only + syarat atribusi Pasal 7(b). Lihat `LICENSE`.
