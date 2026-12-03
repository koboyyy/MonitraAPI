# CLAUDE.md — Aplikasi Monitoring Aktivitas, Kedisiplinan, dan Keuangan Santri

> Baca file ini dulu. Lalu `STATUS.md`. Lalu **hanya** `features/FR-xx` yang sedang dikerjakan + dokumen `docs/` yang dirujuknya. Jangan memuat semua dokumen sekaligus.

## Ringkasan
Sistem digitalisasi pencatatan aktivitas harian, kedisiplinan (kehadiran, perizinan, pelanggaran/pembinaan), dan keuangan (SPP, tagihan, uang saku) santri pada satu pondok pesantren mitra (Politeknik Negeri Bengkalis sebagai sponsor).
- Klien web (pengurus: admin, pimpinan, kepala pengasuhan, bendahara, ustadz) dan klien mobile Android (wali santri, **read-only**) akan mengonsumsi satu REST API yang sama.
- Metode: Extreme Programming (iterasi pendek, test di setiap fitur).

## FASE SAAT INI: API SAJA
Hanya backend REST API yang dibangun. **Jangan** membuat frontend web (EJS/Tailwind/halaman/sesi cookie/CSRF) maupun aplikasi mobile. Semua requirement berbasis layar di `features/` dibaca sebagai **kontrak data/endpoint** untuk klien kelak. Bagian yang menunggu frontend ditandai `[DITUNDA]`.

## Stack (keputusan D-01 di `docs/05-open-questions.md`)
| Lapisan | Pilihan |
|---|---|
| Backend | **Laravel** (versi stabil terbaru; PHP sesuai persyaratannya), Eloquent ORM |
| Database | **SQLite sementara** (file `database/database.sqlite`); rencana pindah ke MySQL kelak (D-16) |
| Auth API | Laravel Sanctum: access token 15 mnt + refresh token 7 hari (ability `refresh`, dirotasi) untuk semua role |
| Validasi | Form Request (pesan Bahasa Indonesia) |
| Respons | API Resource + exception handler terpusat (format `docs/03`) |
| Notifikasi push | Firebase Cloud Messaging via `kreait/laravel-firebase` (tahap akhir) |
| Ekspor | `barryvdh/laravel-dompdf` (PDF), `maatwebsite/excel` (XLSX) |
| Job & jadwal | Laravel Scheduler + Queue (driver `database`) |
| Test | Pest (atau PHPUnit), Feature test untuk endpoint |
| Dokumentasi API | `docs/api/FR-xx.http` per fitur |
| Frontend / Mobile | **[DITUNDA]** (web pengurus; Android Kotlin + Compose untuk wali) |

Arsitektur berlapis: route → controller (tipis) → **Service** (aturan bisnis, `app/Services`) → Eloquent. Service bebas dari konsep HTTP/Request agar dapat dipakai klien mana pun.

## Aturan khusus SQLite (agar mudah pindah ke MySQL)
- Wajib **portabel**: hanya Eloquent/Query Builder dan Schema Builder; **tanpa raw SQL** khusus SQLite/MySQL (fungsi tanggal, `GROUP_CONCAT`, dll.). Hitung tanggal dengan Carbon, bukan fungsi DB.
- Enum disimpan sebagai `string` + validasi di aplikasi/PHP Enum (bukan tipe enum DB). Uang `integer`. JSON via cast `array`.
- Aktifkan `foreign_key_constraints`, mode WAL, dan `busy_timeout` di konfigurasi koneksi SQLite.
- SQLite tidak punya kunci baris: **jangan mengandalkan `lockForUpdate()`**. Operasi keuangan (pembayaran, uang saku, nomor kuitansi) dibungkus `DB::transaction` (mode IMMEDIATE bila tersedia) + constraint unik + retry bila bentrok.
- Semua test berjalan di SQLite in-memory/file terpisah. Sebelum pindah ke MySQL: jalankan seluruh test suite pada MySQL (lihat D-16).

## Aturan keras (tidak boleh dilanggar)
1. **Wali read-only.** Semua endpoint `/api/v1/wali/*` wajib memfilter `santri.wali_id = wali milik user login`. Akses santri milik wali lain → 404 (bukan 403). Tulis test IDOR untuk setiap endpoint wali.
2. **Role check di middleware/Policy**, validasi bisnis di Service, bukan di controller.
3. **Uang = integer rupiah** (tanpa desimal/float). Format tampilan `Rp 1.500.000`.
4. **Keuangan tidak boleh hard delete.** Pembayaran dan transaksi uang saku hanya bisa di-*void* (dengan alasan); koreksi = transaksi baru.
5. **Setiap mutasi tulis `audit_log`** (siapa, aksi, entitas, sebelum/sesudah).
6. **Tanpa integrasi eksternal** (payment gateway, bank, sistem pemerintah). Pembayaran dicatat manual oleh bendahara.
7. **Di luar cakupan:** penilaian akademik/rapor mata pelajaran, kepegawaian, fitur offline-first.
8. Zona waktu `Asia/Jakarta`; tanggal tampil `DD/MM/YYYY`; seluruh UI & pesan error **Bahasa Indonesia**.
9. Jangan menebak. Jika spesifikasi kosong/ambigu: pakai default yang paling konservatif, catat di `docs/05-open-questions.md`, lanjutkan.
10. Tidak ada secret di repo; konfigurasi lewat `.env` (`.env.example` wajib ada; `DB_CONNECTION=sqlite`).
11. **API-first:** tidak ada logika bisnis di controller; tidak ada HTML/view; respons selalu JSON (kecuali unduhan ekspor/kuitansi/file berotorisasi).
12. Kontrak API stabil: jangan ubah bentuk respons yang sudah didokumentasikan tanpa mencatatnya di `STATUS.md`.

## Alur kerja per fitur
1. Baca `features/FR-xx.md` (+ `docs/02-data-model.md` bagian entitas terkait).
2. Buat migrasi → test Pest (dari kriteria `AC-xx.n`, nama test memuat ID) → Service → Form Request/Controller/Resource/route → `docs/api/FR-xx.http`.
3. Test hijau untuk semua AC (kecuali yang `[DITUNDA]`) sebelum lanjut. Centang di `STATUS.md`.
4. Commit kecil: `feat(FR-05): …`, `test(FR-05): …`.

## Definition of Done
- Semua AC fitur lulus (otomatis bila memungkinkan).
- Role matrix di `docs/01-actors-roles.md` ditegakkan & dites (allow + deny).
- Contoh request/respons tiap endpoint tersedia di `docs/api/FR-xx.http`.
- Audit log tercatat; tidak ada N+1 query pada list (eager loading); paginasi aktif.
- `STATUS.md` diperbarui.

## Peta dokumen
| File | Isi | Kapan dibaca |
|---|---|---|
| docs/00-overview | Tujuan, ruang lingkup, batasan, asumsi, glosarium | Sekali di awal |
| docs/01-actors-roles | Aktor + matriks hak akses | Setiap fitur (cek role) |
| docs/02-data-model | Entitas, kolom, relasi, enum | Saat migrasi/query |
| docs/03-api-conventions | Format API, error, auth, paginasi | Saat membuat endpoint |
| docs/04-nfr-and-testing | NFR, strategi & checklist uji | Saat test / hardening |
| docs/05-open-questions | Keputusan tertunda + default | Saat ragu |

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
