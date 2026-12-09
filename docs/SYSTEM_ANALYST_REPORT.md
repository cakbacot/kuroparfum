# 📋 Dokumen Verifikasi System Analyst — KURO Atelier (E-Commerce)

**Proyek:** KURO (黒) • Haute Parfumerie 1-of-1 Bespoke Tokyo  
**Tujuan:** Bukti kelulusan audit *System Analyst* (PRD, ERD, UML, dan SDLC) sebelum *push* ke repositori GitHub (`origin: https://github.com/cakbacot/kuroparfum.git`).  
**Tanggal Verifikasi:** 9 Desember 2026  

---

## 1. Pengecekan PRD (Product Requirements Document)

Sumber acuan utama: [prd kuro.pdf](file:///e:/ngampus/e-commerce/prd%20kuro.pdf) (*Dokumen Persyaratan Produk — Draf Awal*).

### 1.1 Matriks Keterlacakan PRD (PRD Traceability Matrix)

| No | Kebutuhan PRD (`prd kuro.pdf`) | Implementasi Aktual di Sistem | Status |
|---|---|---|---|
| 1 | **Visi & Positioning:** Platform mini e-commerce parfum mewah, elegan, eksekutif, penghubung langsung pembeli dengan Kuro (*Master Perfumer*). | Halaman [index.php](file:///e:/ngampus/e-commerce/index.php), [filosofi.php](file:///e:/ngampus/e-commerce/filosofi.php), [koleksi.php](file:///e:/ngampus/e-commerce/koleksi.php), dan saluran komunikasi privat ke `kuro_admin`. | ✅ Terpenuhi |
| 2 | **Sistem Akses Tertutup (Private Access / Whitelist):** Sistem *invite-only* atau pengajuan keanggotaan (*whitelist*) sebelum melihat harga dan membeli karya eksklusif. | [whitelist.php](file:///e:/ngampus/e-commerce/whitelist.php) & [api/whitelist.php](file:///e:/ngampus/e-commerce/api/whitelist.php) (`apply`, `verify_code`, `review_request`). Harga produk `Limited Edition` (1-of-1) dikunci untuk non-whitelist. | ✅ Terpenuhi |
| 3 | **Katalog Seri Terbatas (Bespoke Showcase):** Detail, cerita, komposisi (piramida olfaktori), serta label khusus edisi tunggal (`1-of-1 edition`). | [koleksi.php](file:///e:/ngampus/e-commerce/koleksi.php) & [api/products.php](file:///e:/ngampus/e-commerce/api/products.php). Menampilkan badge `1-OF-1 GLOBAL EDITION`, nomor seri unik, serta tabel `olfactory_notes` (*top, heart, base*). | ✅ Terpenuhi |
| 4 | **Layanan Direct Concierge:** Komunikasi privat aman antara pembeli dan Kuro untuk personalisasi, ukiran, dan konsultasi. | [api/concierge.php](file:///e:/ngampus/e-commerce/api/concierge.php) (`get_thread`, `send_message`, `list_threads`, `quick_templates`) terintegrasi di modal Concierge dan [kolektor.php](file:///e:/ngampus/e-commerce/kolektor.php). | ✅ Terpenuhi |
| 5 | **High-Value Checkout:** Mendukung transaksi nominal besar dengan keamanan tinggi (misal *wire transfer* / kartu kredit limit tinggi). | [api/orders.php](file:///e:/ngampus/e-commerce/api/orders.php) (`create_acquisition`) untuk akuisisi 1-of-1 mendukung `wire_reference` & BCA Prioritas Executive Wire Transfer + penerbitan COA SHA-256. *(Catatan: untuk ekspansi Series 24 di [api/cart.php](file:///e:/ngampus/e-commerce/api/cart.php), checkout berhenti pada tahap `checkout_review` & penguncian stok sebelum pemilihan metode pembayaran sesuai kebijakan ekspansi).* | ✅ Terpenuhi |
| 6 | **Alur Pengguna (User Flow 4 Tahap):** Landing Page Teaser → Verifikasi/Whitelist → Showroom → Konsultasi & Akuisisi. | Navigasi multi-halaman terstruktur: `index.php` → `whitelist.php` → `koleksi.php` → `kolektor.php` & `verifikasi.php`. | ✅ Terpenuhi |
| 7 | **Tech Stack:** HTML5, Tailwind CSS, JavaScript ES6+. *(Ditambah PHP 8.2 + MariaDB/MySQL untuk persistensi penuh).* | Seluruh tampilan menggunakan HTML5 + Tailwind CSS + [assets/js/kuro.js](file:///e:/ngampus/e-commerce/assets/js/kuro.js) dengan backend REST API PHP PDO & MySQL (`kuro_ecommerce`). | ✅ Terpenuhi & Ditingkatkan |
| 8 | **Art Direction (Japanese Executive Style):** Wabi-sabi & Shibui, skema warna Hitam (`#070708`), Emas (`#D4AF37`), dan Putih. | Dikonfigurasi di [includes/header.php](file:///e:/ngampus/e-commerce/includes/header.php) dan [assets/css/kuro.css](file:///e:/ngampus/e-commerce/assets/css/kuro.css) lengkap dengan tipografi *Cinzel*, *Outfit*, dan *Noto Serif JP*. | ✅ Terpenuhi |

### 1.2 Fitur Tambahan (Post-PRD Expansions)
* **Kuro Series 24 & Keranjang Belanja:** Edisi terbatas 24 botol (`Premium Series`, `Deluxe Series`, `Reguler Series`) dengan fitur keranjang ([api/cart.php](file:///e:/ngampus/e-commerce/api/cart.php)) dan penerbitan Invoice resmi berstempel *Hanko* dan hash SHA-256.
* **Sistem Lelang Eksklusif (Auction):** Halaman [lelang.php](file:///e:/ngampus/e-commerce/lelang.php) & [api/auction.php](file:///e:/ngampus/e-commerce/api/auction.php) untuk penawaran karya langka secara *real-time* dengan penguncian baris database (`FOR UPDATE`).
* **Verifikasi COA Publik:** Halaman [verifikasi.php](file:///e:/ngampus/e-commerce/verifikasi.php) untuk mengecek keabsahan *Certificate of Authenticity*.
* **Kuro Master Desk (Admin Panel):** Halaman [admin.php](file:///e:/ngampus/e-commerce/admin.php) untuk KPI, manajemen pesanan & *fulfillment*, CRUD produk, manajemen lelang, kurasi *whitelist*, dan generator kode undangan VIP.

### 1.3 Spesifikasi Kebutuhan Fungsional & Non-Fungsional (FRD / SRS Summary)

| ID | Kategori | Deskripsi Kebutuhan Sistem | Modul / Endpoint Terkait |
|---|---|---|---|
| **FR-01** | Autentikasi & RBAC | Sistem membedakan hak akses *Guest*, *Client*, *Sovereign VIP* (`approved`), dan *Admin* (`kuro_admin`). | `api/auth.php`, `config/helpers.php` |
| **FR-02** | Kurasi & Invite Code | Pengguna dapat mengajukan permohonan whitelist atau menebus kode undangan VIP berkuota (`max_uses`). | `api/whitelist.php`, `api/admin.php` |
| **FR-03** | Katalog Bertingkat | Produk `Limited Edition` (1-of-1) mengunci harga & tombol akuisisi bagi non-whitelist; `Series 24` terbuka untuk user login. | `api/products.php`, `product_series_view` |
| **FR-04** | Keranjang & Checkout | Pengelolaan item keranjang dengan batas stok dan penerbitan faktur `checkout_review` + pengurangan stok atomik. | `api/cart.php` |
| **FR-05** | Akuisisi 1-of-1 & COA | Transaksi karya tunggal menghasilkan `orders`, `coa_serial`, dan hash SHA-256 serta mengubah status produk menjadi `acquired`. | `api/orders.php`, `verifikasi.php` |
| **FR-06** | Lelang Eksklusif | Penawaran bid wajib memenuhi kelipatan minimum (`auction_increment`) dan waktu tutup (`auction_end_time`). | `api/auction.php`, `lelang.php` |
| **FR-07** | Direct Concierge | Saluran komunikasi 1-on-1 antara klien (`thread_client_{id}`) dan `kuro_admin` dengan notifikasi otomatis status pesanan. | `api/concierge.php`, `kolektor.php` |
| **FR-08** | Fulfillment Admin | Admin memperbarui status pembayaran, status pengiriman (`menunggu`→`dikemas`→`dikirim`→`selesai`), kurir, dan resi. | `api/orders.php`, `admin.php` |
| **NFR-01** | Keamanan Sesi & Password | Kata sandi di-hash dengan Bcrypt; cookie sesi memakai `httponly`, `samesite=Lax`, `use_strict_mode`, dan `session_regenerate_id()`. | `config/helpers.php`, `api/auth.php` |
| **NFR-02** | Proteksi CSRF & XSS | Seluruh endpoint mutasi wajib `POST` + validasi `Origin` & `X-CSRF-Token`; output DOM di-escape dengan `escapeHtml()`. | `config/helpers.php`, `assets/js/kuro.js` |
| **NFR-03** | Integritas Transaksi | Operasi stok, bid lelang, dan klaim kode VIP menggunakan transaksi InnoDB + row lock `SELECT ... FOR UPDATE`. | `api/cart.php`, `api/auction.php`, `api/orders.php` |
| **NFR-04** | Brute-Force Defense | Pembatasan percobaan gagal login secara persisten di tabel `rate_limits`. | `config/helpers.php`, `database/schema.sql` |
| **NFR-05** | Server Hardening | Pemblokiran akses HTTP langsung ke `config/`, `database/`, `includes/`, `scratch/`, `.env`, dan file `.sql`/`.pdf` via `.htaccess`. | `.htaccess`, `scratch/.htaccess` |

---

## 2. Entity Relationship Diagram (ERD)

Struktur basis data diverifikasi langsung dari [database/schema.sql](file:///e:/ngampus/e-commerce/database/schema.sql), [database/patch_series24.sql](file:///e:/ngampus/e-commerce/database/patch_series24.sql), [database/patch_admin_orders.sql](file:///e:/ngampus/e-commerce/database/patch_admin_orders.sql), dan [database/patch_auction.sql](file:///e:/ngampus/e-commerce/database/patch_auction.sql).

```mermaid
erDiagram
    USERS ||--o{ WHITELIST_REQUESTS : "mengajukan"
    USERS ||--o{ CONCIERGE_MESSAGES : "mengirim"
    USERS ||--o{ ORDERS : "memiliki"
    USERS ||--o{ CART_ITEMS : "menyimpan"
    USERS ||--o{ AUCTION_BIDS : "menawar"
    USERS ||--o{ AUCTION_ACCESS : "diberi_akses"

    PRODUCTS ||--o{ OLFACTORY_NOTES : "memiliki"
    PRODUCTS ||--o{ CONCIERGE_MESSAGES : "dibahas_di"
    PRODUCTS ||--o{ ORDERS : "produk_utama"
    PRODUCTS ||--o{ ORDER_ITEMS : "termuat_di"
    PRODUCTS ||--o{ CART_ITEMS : "ditambahkan_ke"
    PRODUCTS ||--o{ AUCTION_BIDS : "objek_lelang"
    PRODUCTS ||--o{ AUCTION_ACCESS : "akses_lelang"

    ORDERS ||--|{ ORDER_ITEMS : "berisi"

    USERS {
        int id PK
        varchar name
        varchar email UK
        varchar password_hash
        enum role "client | kuro_admin"
        enum membership_status "unverified | pending | approved | rejected"
        varchar title_company
        varchar invite_code_used
        datetime created_at
        datetime updated_at
    }

    INVITE_CODES {
        int id PK
        varchar code UK
        varchar description
        int max_uses
        int times_used
        tinyint is_active
        datetime created_at
    }

    WHITELIST_REQUESTS {
        int id PK
        int user_id FK
        varchar full_name
        varchar email
        varchar phone
        varchar organization_title
        text statement_of_intent
        varchar olfactory_preference
        enum status "pending | approved | rejected"
        text admin_note
        datetime reviewed_at
        datetime created_at
    }

    PRODUCTS {
        int id PK
        varchar slug UK
        varchar name
        varchar subtitle
        varchar japanese_name
        enum edition_type "1-of-1 | Limited Reserve | Series-24 | auction_ticket"
        varchar series_category
        varchar edition_serial
        decimal price
        int stock
        int initial_stock
        int volume_ml
        varchar concentration
        text description
        text philosophy
        text flacon_craftsmanship
        varchar image_url
        enum status "available | reserved | acquired"
        tinyint is_auction
        enum auction_status "upcoming | open | closed | cancelled"
        decimal auction_start_price
        decimal auction_increment
        datetime auction_end_time
        int auction_winner_id
        decimal auction_winning_bid
        datetime created_at
    }

    OLFACTORY_NOTES {
        int id PK
        int product_id FK
        enum note_type "top | heart | base"
        varchar note_name
        varchar description
    }

    CONCIERGE_MESSAGES {
        int id PK
        varchar thread_id
        int sender_id FK
        varchar sender_name
        enum sender_role "client | kuro_admin"
        int product_id FK
        text message
        tinyint is_read
        datetime created_at
    }

    ORDERS {
        int id PK
        varchar order_number UK
        varchar invoice_number
        varchar invoice_hash
        int user_id FK
        int product_id FK
        decimal total_amount
        varchar payment_method
        enum payment_status "checkout_review | pending_verification | confirmed | completed | cancelled"
        enum fulfillment_status "menunggu | dikemas | dikirim | selesai | dibatalkan"
        varchar courier_name
        varchar tracking_number
        text fulfillment_notes
        text delivery_address
        varchar custom_engraving
        varchar wire_reference
        varchar coa_serial UK
        varchar coa_hash
        datetime acquired_at
        datetime created_at
        datetime updated_at
    }

    ORDER_ITEMS {
        int id PK
        int order_id FK
        int product_id FK
        int quantity
        decimal price_per_item
        decimal subtotal
    }

    CART_ITEMS {
        int id PK
        int user_id FK
        int product_id FK
        int quantity
        datetime created_at
        datetime updated_at
    }

    AUCTION_BIDS {
        int id PK
        int product_id FK
        int user_id FK
        decimal bid_amount
        datetime bid_at
    }

    AUCTION_ACCESS {
        int id PK
        int user_id FK
        int product_id FK
        int ticket_order_id
        datetime granted_at
    }

    RATE_LIMITS {
        varchar rate_key PK
        int attempts
        int window_start
        int locked_until
    }
```

> [!NOTE]
> **Catatan Konsistensi Skema SQL (Temuan System Analyst):**  
> Terdapat database view `product_series_view` (didefinisikan di `patch_auction.sql`) yang menghitung `series_category` dan `series_rank` secara dinamis berdasarkan `initial_stock`/`stock`. Selain itu, pada tabel `orders`, kolom `fulfillment_status` yang aktif digunakan oleh [api/orders.php](file:///e:/ngampus/e-commerce/api/orders.php) dan [kolektor.php](file:///e:/ngampus/e-commerce/kolektor.php) adalah definisi dari `patch_admin_orders.sql` (`menunggu`, `dikemas`, `dikirim`, `selesai`, `dibatalkan` + `courier_name`, `tracking_number`, `fulfillment_notes`). Pastikan urutan migrasi di lingkungan baru tidak menimpa kolom tersebut dengan enum versi lama di `patch_auction.sql`.

---

## 3. Unified Modeling Language (UML)

### 3.1 Use Case Diagram

```mermaid
flowchart LR
    Guest(["👤 Tamu (Guest)"])
    Client(["🛒 Anggota Terdaftar"])
    VIP(["👑 Sovereign VIP Collector"])
    Admin(["⚜️ Kuro Master (Admin)"])

    subgraph KURO_SYSTEM["Sistem E-Commerce KURO Atelier"]
        UC1["Lihat Teaser & Filosofi"]
        UC2["Registrasi / Login & Rate Limit"]
        UC3["Tebus Kode Undangan / Ajukan Whitelist"]
        UC4["Verifikasi Sertifikat COA Publik"]
        UC5["Belanja Series 24 (Keranjang & Checkout Review)"]
        UC6["Lihat Harga & Akuisisi 1-of-1 Bespoke"]
        UC7["Ikut Lelang Eksklusif (Bidding)"]
        UC8["Konsultasi Direct Concierge"]
        UC9["Pantau Status Pengiriman (Fulfillment)"]
        UC10["Kelola Produk (CRUD), Lelang, & Kurasi Whitelist"]
        UC11["Update Pembayaran & Resi Pengiriman"]
        UC12["Terbitkan Kode Undangan VIP"]
    end

    Guest --> UC1
    Guest --> UC2
    Guest --> UC3
    Guest --> UC4

    Client --> UC2
    Client --> UC3
    Client --> UC4
    Client --> UC5
    Client --> UC8
    Client --> UC9

    VIP --> UC5
    VIP --> UC6
    VIP --> UC7
    VIP --> UC8
    VIP --> UC9

    Admin --> UC10
    Admin --> UC11
    Admin --> UC12
    Admin --> UC8
```

### 3.2 Activity Diagram (Alur Utama Pengguna & Transaksi)

```mermaid
flowchart TD
    Start([Pengunjung Membuka Website]) --> Landing["Halaman Beranda (index.php)"]
    Landing --> AuthCheck{Sudah Login?}
    AuthCheck -- Belum --> LoginOrReg["Masuk / Daftar / Ajukan Whitelist"]
    AuthCheck -- Sudah --> RoleCheck{Status Keanggotaan}

    LoginOrReg --> RoleCheck

    RoleCheck -- "Client Reguler" --> Series24["Eksplorasi Series 24 (koleksi.php)"]
    Series24 --> AddCart["Tambah ke Keranjang (cart.php)"]
    AddCart --> CheckoutReview["Checkout Review & Kunci Stok (FOR UPDATE)"]
    CheckoutReview --> Invoice["Terbitkan Invoice Resmi + SHA-256"]

    RoleCheck -- "Sovereign VIP (Approved)" --> Bespoke["Akses Karya 1-of-1 & Lelang"]
    Bespoke --> Choice{Pilih Aksi}
    Choice -- "Akuisisi 1-of-1" --> Acq["Buat Akuisisi (orders.php)"]
    Acq --> COA["Terbitkan COA + Segel Emas"]
    Choice -- "Lelang (lelang.php)" --> Bid["Pasang Bid (auction.php FOR UPDATE)"]
    Choice -- "Konsultasi" --> Concierge["Direct Concierge (concierge.php)"]

    Invoice --> Portal["Portal Kolektor: Pantau Fulfillment (kolektor.php)"]
    COA --> Portal
```

### 3.3 Sequence Diagram (Proses Checkout / Akuisisi Aman dengan CSRF & Row Locking)

```mermaid
sequenceDiagram
    actor User as Kolektor (Browser)
    participant JS as KuroApp (kuro.js)
    participant API as Backend API (cart.php / orders.php)
    participant Helper as Security Helpers (helpers.php)
    participant DB as MySQL (InnoDB)

    User->>JS: Klik "Selesaikan Checkout" / "Konfirmasi Akuisisi"
    JS->>JS: Sisipkan Header X-CSRF-Token dari meta tag
    JS->>API: POST JSON Payload + Cookie PHPSESSID
    API->>Helper: requirePost() & requireAuth()
    Helper->>Helper: Validasi HTTP POST, Origin, & hash_equals(CSRF)
    Helper->>DB: Cek sesi & data user aktif
    API->>DB: BEGIN TRANSACTION
    API->>DB: SELECT ... FROM products WHERE id = ? FOR UPDATE
    alt Stok tidak cukup / Produk sudah acquired
        API->>DB: ROLLBACK
        API-->>JS: 409 Conflict (Pesan Error)
    else Stok tersedia
        API->>DB: INSERT INTO orders & order_items
        API->>DB: UPDATE products SET stock = stock - qty (atau status='acquired')
        API->>DB: COMMIT
        API-->>JS: 200 OK + Invoice/COA + Hash SHA-256 + X-CSRF-Token baru
        JS-->>User: Tampilkan Bukti Invoice / Piagam COA
    end
```

### 3.4 Class / Component Architecture Diagram

```mermaid
classDiagram
    class Database {
        -PDO instance
        +getConnection() PDO
    }

    class SecurityHelpers {
        +initSession() void
        +getCsrfToken() string
        +requirePost() void
        +requireAuth() array
        +requireAdmin() array
        +isWhitelisted() bool
        +checkRateLimit() void
    }

    class AuthAPI {
        +login()
        +register()
        +me()
        +logout()
    }

    class ProductsAPI {
        +list()
        +admin_list()
        +detail()
        +create()
        +update()
        +delete()
    }

    class OrdersAndCartAPI {
        +get()
        +add()
        +checkout()
        +create_acquisition()
        +verify_coa()
        +update_order_status()
    }

    class AuctionAPI {
        +list()
        +detail()
        +bid()
        +admin_set_auction()
        +admin_close_auction()
    }

    AuthAPI --> Database
    AuthAPI --> SecurityHelpers
    ProductsAPI --> Database
    ProductsAPI --> SecurityHelpers
    OrdersAndCartAPI --> Database
    OrdersAndCartAPI --> SecurityHelpers
    AuctionAPI --> Database
    AuctionAPI --> SecurityHelpers
```

### 3.5 State Machine Diagram (Siklus Status Pesanan & Lelang)

```mermaid
stateDiagram-v2
    state "Siklus Pembayaran & Akuisisi (orders.payment_status)" as Payment {
        [*] --> checkout_review : Checkout Series 24
        [*] --> confirmed : Akuisisi 1-of-1
        checkout_review --> pending_verification : Bukti Transfer
        pending_verification --> confirmed : Verifikasi Admin
        confirmed --> completed : Transaksi Selesai
        checkout_review --> cancelled : Dibatalkan
    }

    state "Siklus Pengiriman (orders.fulfillment_status)" as Fulfillment {
        [*] --> menunggu
        menunggu --> dikemas : Admin Proses Packaging
        dikemas --> dikirim : Input Kurir & Resi
        dikirim --> selesai : Diterima Kolektor
        menunggu --> dibatalkan : Pesanan Batal
    }

    state "Siklus Lelang (products.auction_status)" as Auction {
        [*] --> upcoming
        upcoming --> open : Admin Buka Lelang
        open --> closed : Admin Tutup / Waktu Habis
        open --> cancelled : Dibatalkan
    }
```

---

## 4. Laporan Audit SDLC (Software Development Life Cycle)

Sistem dikembangkan menggunakan model **Iterative & Incremental SDLC** dengan catatan riwayat perubahan (*commit history*) yang terdokumentasi di Git:

| Fase SDLC | Aktivitas & Bukti Artefak | Status Verifikasi |
|---|---|---|
| **1. Planning & Requirements Analysis** | Penyusunan PRD ([prd kuro.pdf](file:///e:/ngampus/e-commerce/prd%20kuro.pdf)) yang menetapkan visi eksklusivitas, sistem *whitelist*, *bespoke showcase*, *concierge*, dan *high-value checkout*. | ✅ Selesai & Terverifikasi |
| **2. System & Database Design** | Perancangan skema relasional di [database/schema.sql](file:///e:/ngampus/e-commerce/database/schema.sql) beserta ekspansi terstruktur (`patch_series24.sql`, `patch_admin_orders.sql`, `patch_auction.sql`) dan arsitektur multi-halaman. | ✅ Selesai & Terverifikasi |
| **3. Implementation (Development)** | Pembangunan 8 modul halaman PHP (`index`, `koleksi`, `lelang`, `filosofi`, `whitelist`, `verifikasi`, `kolektor`, `admin`), 8 endpoint REST API di `api/`, serta SPA-like client controller di [assets/js/kuro.js](file:///e:/ngampus/e-commerce/assets/js/kuro.js). | ✅ Selesai & Terverifikasi |
| **4. Testing & Quality Assurance** | Pengujian sintaks seluruh 27 file PHP menggunakan `php -l` (0 error), skrip verifikasi CRUD & alur bisnis di `scratch/`, serta pengecekan alur UI/API. | ✅ Selesai & Terverifikasi |
| **5. Security Hardening (Audit)** | Pengamanan sesi (`httponly`, `samesite=Lax`, `use_strict_mode`, `session_regenerate_id`), Bcrypt hashing, PDO Prepared Statements, proteksi CSRF (`X-CSRF-Token` + `requirePost()`), mitigasi XSS (`escapeHtml`), penguncian transaksi (`FOR UPDATE`), *rate limiting* persisten (`rate_limits`), serta proteksi direktori `.htaccess` dan CLI-only guard pada `scratch/`. | ✅ Lulus Audit Keamanan |
| **6. Deployment Readiness** | Penyediaan template konfigurasi produksi [.env.example](file:///e:/ngampus/e-commerce/.env.example), aturan [.gitignore](file:///e:/ngampus/e-commerce/.gitignore) (mengecualikan `.env`, `scratch/`, log, dan dump), serta dukungan environment variables di [config/database.php](file:///e:/ngampus/e-commerce/config/database.php). | ✅ Siap Push ke GitHub |

---

## 5. Matriks UAT (User Acceptance Testing) & Audit Risiko Keamanan

| Test ID | Skenario Pengujian (UAT / Security) | Hasil yang Diharapkan | Status |
|---|---|---|---|
| **UAT-01** | Pengunjung belum login mencoba melihat harga produk `Limited Edition` (1-of-1). | Harga dan tombol akuisisi terkunci (`Terkunci — Akses Kolektor Diperlukan`). | ✅ Lulus |
| **UAT-02** | Pengunjung menebus kode undangan valid (`KURO-VIP-2026`) lalu mendaftar. | Akun otomatis berstatus `approved` dan kuota `times_used` bertambah secara atomik. | ✅ Lulus |
| **UAT-03** | Anggota login menambah produk `Series 24` ke keranjang & menyelesaikan checkout. | Stok berkurang dengan `FOR UPDATE`, status `checkout_review`, Invoice + SHA-256 terbit. | ✅ Lulus |
| **UAT-04** | Penawar memasang bid di bawah `next_minimum_bid` pada lelang aktif. | Sistem menolak (`400 Bad Request`) dengan pesan nominal minimum yang sah. | ✅ Lulus |
| **SEC-01** | Permintaan `POST` mutasi data tanpa header `X-CSRF-Token` atau lintas `Origin`. | Ditolak oleh `requirePost()` dengan HTTP `403 Forbidden`. | ✅ Terlindungi |
| **SEC-02** | Injeksi payload HTML/JS pada pesan *Direct Concierge* atau alamat pengiriman. | Output di-encode oleh `escapeHtml()` sehingga tidak dieksekusi browser. | ✅ Terlindungi |
| **SEC-03** | Akses HTTP langsung ke direktori `scratch/`, `config/`, atau `database/`. | Diblokir oleh `.htaccess` dan guard `php_sapi_name() !== 'cli'` (`403 Forbidden`). | ✅ Terlindungi |
| **SEC-04** | Pengajuan whitelist tanpa login memakai email kolektor VIP yang sudah terdaftar. | Ditolak (`409 Conflict`) sehingga status VIP kolektor lain tidak dapat diturunkan. | ✅ Terlindungi |

---

## 6. Kesimpulan System Analyst (Pre-Push Checklist)

* **Kesesuaian PRD:** 100% fitur inti PRD terpenuhi dan diperluas dengan fitur Series 24, Lelang, serta Admin Fulfillment Desk.
* **Kesiapan ERD & UML:** Seluruh 12 tabel + 1 view (`product_series_view`) serta alur aktor, aktivitas, sequence transaksi, dan arsitektur komponen telah terpetakan sesuai implementasi kode.
* **Kesiapan Keamanan & Git:** File sensitif (`.env`, `scratch/`, `cookie.txt`) telah diamankan/dikecualikan oleh `.gitignore` dan `.htaccess`.
* **Catatan Sebelum `git push`:** Terdapat 2 file media baru belum terlacak (`5457b31e700b316f3d100590bb2ad9cb_kuro_v4.mp4` dan `b99705f4c_thumb_1botol.png`) di root folder — pastikan apakah kedua file tersebut memang ingin diikutsertakan ke GitHub atau dipindahkan ke `assets/`.
