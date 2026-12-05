# Work-Flow ของระบบ MedAlert

> ไฟล์นี้ต้องอ่านก่อนเพิ่ม/แก้ไข feature, module หรือ workflow ใดๆ ในระบบเสมอ
> เพื่อไม่ให้กระทบสถาปัตยกรรมและกฎเหล็กที่มีอยู่

## 1. ภาพรวม Data Flow

```mermaid
flowchart LR
    A["🏥 HOSxP<br/>MySQL V3 / PostgreSQL XE4<br/>(อ่านอย่างเดียวเท่านั้น)"] -->|Ingest: SELECT เท่านั้น| B["⚙️ MedAlert_DB<br/>MySQL — Queue ต่อโมดูล + users<br/>อ่าน-เขียนได้เต็มที่"]
    B -->|Send: POST Flex Message| C["📡 MOPHAlert API<br/>client-key / secret-key ต่อโมดูล"]
    C -->|ส่งต่อ| D["💬 LINE<br/>กลุ่มเจ้าหน้าที่ต่อโมดูล"]
    B -.->|mirror หลัง Send สำเร็จ<br/>เฉพาะ 11/13 โมดูล ดู §4| E["✈️ Telegram"]
```

13 Alert Module ทางคลินิก + 1 การแจ้งเตือนระบบ (`system_update` — ไม่ใช่ Alert Module
ตามนิยามใน CONTEXT.md) ดูตารางเต็มที่ [CONTEXT.md § Alert Modules](CONTEXT.md) และแผนที่
ไฟล์ต่อโมดูลที่ [docs/PROJECT-STRUCTURE.md](docs/PROJECT-STRUCTURE.md)

## 2. กฎเหล็กข้อที่ 1 — HOSxP ต้อง Read-Only เท่านั้น ห้ามเขียนเด็ดขาด

**ทุก query ต่อ HOSxP ต้องเป็น SELECT เท่านั้น ห้าม CREATE, INSERT, UPDATE, DELETE, ALTER,
DROP ไม่ว่ากรณีใดทั้งสิ้น** — นี่คือกฎที่พลาดไม่ได้ที่สุดของทั้งระบบ เพราะ HOSxP คือ
ฐานข้อมูลจริงของโรงพยาบาล ไม่ใช่ของระบบนี้

- เหตุผล/ประวัติการตัดสินใจ: ดู [ADR-0001](docs/adr/0001-split-readonly-hosxp-source-from-mysql-medalert-store.md)
- ทางเข้าถึง HOSxP มีทางเดียว: `hosxp_db()` ใน `config.php` — ไฟล์ที่อ่าน HOSxP ทั้งหมด
  อยู่ใน `sources/<mod>_source.php` เรียก `->query()`/`->prepare()` ด้วย SELECT ล้วน
  (ตรวจทุกไฟล์แล้ว ณ วันที่เขียนเอกสารนี้ — ไม่พบข้อยกเว้น)

> ⚠️ **Known gap — บังคับจริงแค่ครึ่งเดียว**: `hosxp_db()` บังคับ read-only ระดับ session
> จริงเฉพาะ dialect PostgreSQL (HOSxP XE4) ด้วย `SET SESSION CHARACTERISTICS AS
> TRANSACTION READ ONLY` — ส่วน dialect MySQL (HOSxP V3) **ไม่มีการบังคับระดับ session
> เลย** พึ่งวินัยของโค้ดล้วนๆ (`hosxp_db()` คืน PDO object เต็มรูปแบบ ไม่มีอะไรกัน
> โครงสร้างถ้ามีคนเผลอเขียน `->exec("INSERT...")`)
>
> **กฎเสริมจากช่องโหว่นี้**: ทุกครั้งที่แก้/เพิ่มโค้ดที่เรียก `hosxp_db()` ต้องตรวจด้วยตา
> เปล่าว่าเป็น SELECT เท่านั้น ห้ามพึ่ง driver ช่วยกัน เพราะ MySQL dialect ไม่ช่วยอะไรเลย

## 3. Pipeline มาตรฐานของ 1 Alert Module

ใช้ terminology ตาม [CONTEXT.md](CONTEXT.md) เป๊ะๆ: **Alert Module → Ingest → Queue →
Send → MOPHAlert**

```
Cron (Task Scheduler) → Worker.php → Ingest (Source Query → HOSxP, SELECT เท่านั้น)
  → เขียนลง Queue (MedAlert_DB, <mod>_queue) → Send (worker เดียวกัน หรือ *_queue_action.php)
  → POST ไป MOPHAlert (client-key/secret-key เฉพาะโมดูล) → LINE (ฝั่ง MOPH ส่งต่อเอง)
                                                           → Telegram mirror (แยก path, ดู §4)

Queue UI (<mod>_queue_ui.php) ให้ผู้ใช้ดู Pending/Sent และกด Resend/Requeue/ล้าง Error เอง
```

ตัวอย่างจริงครบวงจร 1 module (`had` — HAD Alert):

| ขั้นตอน | ไฟล์ |
|---|---|
| Ingest query จาก HOSxP | `sources/had_source.php` (`had_source_rows()`) |
| Worker (ingest+send รวมไฟล์เดียว) | `HAD.php` |
| Cron trigger | `run_had.bat` ← `task/HAD_Auto Sender.xml` (ทุก 5 นาที) |
| Queue table | `had_queue` (schema: `had_queue.sql`) |
| Queue UI | `had_queue_ui.php` |
| Action handler (resend/requeue/clear) | `had_queue_action.php` |
| Flex payload builder | `flex_builders.php` (`buildHadPayload()`) |
| ช่วงเวลาแจ้งเตือน (เฉพาะ HAD) | `alert_window_loader.php` + `secrets/alert_windows.json` (ดู §6b) |

ทุกโมดูลตามรูปแบบเดียวกัน ต่างกันแค่ชื่อไฟล์ตาม module — ดูตารางเต็มที่
[docs/PROJECT-STRUCTURE.md](docs/PROJECT-STRUCTURE.md)

- **Queue เป็น MedAlert_DB เท่านั้น** — status column มาตรฐานทุก module: `status`
  (0=Pending, 1=Sent), `attempt`, `last_error`, `last_attempt_at`, `sent_at`, `out_ref`,
  `line_message_id`, `created_at`
- **Requeue ไม่ส่งเอง** — แค่ reset `status=0, attempt=0` กลับไปเป็น Pending รอ Cron
  worker รอบถัดไปมาส่งจริง → ถ้า module นั้นไม่มี scheduled task ใน `task/` ติดตั้งอยู่จริง
  Requeue จะค้าง Pending ตลอดไป (เช็ค Task Scheduler ก่อนสงสัยว่า Requeue พัง)
- **เฉพาะ HAD: คิวค้าง Pending อาจมาจาก Alert Window ไม่ใช่ Cron** — ถ้า
  `secrets/alert_windows.json` เปิดใช้อยู่และตอนนี้อยู่นอกช่วง worker จะข้ามขั้น Send
  โดยตั้งใจ (Ingest ยังวิ่งปกติ) ดูบรรทัด `SKIP SEND:` ใน `logs/had_task_run.log`
  หรือแถบสถานะบนหน้า `had_queue_ui.php` ก่อนไล่หาสาเหตุอื่น (ดู §3b และ `docs/adr/0003`)
- **MOPH key ต้องอ้าง constant เฉพาะโมดูล** (`<MOD>_CLIENT_KEY`/`<MOD>_SECRET_KEY` จาก
  `moph_keys_loader.php`) ห้ามอ้าง `MOPH_CLIENT_KEY` ตรงๆ ในโค้ด module ใหม่ — ไม่งั้น key
  เฉพาะโมดูลที่ตั้งในหน้า `moph_keys_admin.php` จะไม่มีผล (เคยพลาดกับ covid มาแล้ว)
- **Module worker ต้อง `require config.php` ก่อน define constant ใดๆ เสมอ** — เคยพลาด
  (dengue เจอ 401 เพราะ define key ก่อน config.php โหลด)

## 3b. Alert Window — จำกัดเวลาส่ง (ตอนนี้มีเฉพาะ HAD)

ปกติทุกโมดูลส่งทันทีที่ Cron เจอ Pending ตลอด 24 ชม. แต่ HAD ตั้ง **ช่วงเวลาแจ้งเตือน**
(เช่น 16:30-08:00 ข้ามเที่ยงคืน) ได้จากปุ่มในหน้า `had_queue_ui.php` เก็บที่
`secrets/alert_windows.json` อ่านผ่าน `alert_window_loader.php`

- **กั้นเฉพาะขั้น Send — Ingest ยังวิ่งทั้งวัน** คิวจึงขึ้นเป็น Pending ระหว่างวันตามจริง
- **Auto-send ตัดสินรายแถวด้วย Rx Time — ไม่ใช่ flush backlog ทั้งหมดตอนหน้าต่างเปิด**
  (ADR-0003 → ADR-0004 → ADR-0005) เฉพาะแถวที่เวลาสั่งยาใน HOSxP (`had_queue.rx_at` =
  `rxdate`+`rxtime`, ยาเดิมหลายครั้งต่อวันเก็บเวลาล่าสุด, ไม่มีค่าใช้ `created_at` แทน) ตกอยู่ใน
  ช่วงเวลาเท่านั้นที่ถูก auto-send — แถวที่สั่งนอกช่วงจะค้าง Pending **ตลอดไป** แม้หน้าต่างจะเปิดใน
  รอบถัดไปก็ตาม กรองที่ SQL `WHERE` ของ `had_send_pending()` ตรงๆ ด้วย
  `COALESCE(rx_at, created_at)` (กัน starvation จากแถวเก่าบัง `ORDER BY id ASC LIMIT 50`)
  ต้องสั่งส่งเองทาง "ส่งซ้ำทันที" เท่านั้น — **HAD ตัด Re-queue ออกไปเลย** เพราะ Re-queue ไม่แตะ
  เวลาที่ใช้ตัดสิน จะกลายเป็นปุ่มไม่มีผลกับแถวนอกช่วง (Dashboard จะเห็นยอด "รอส่ง" ไต่ขึ้นทุกวัน
  สำหรับแถวนอกช่วงที่ไม่มีใครสั่งส่งเอง — ไม่ใช่บั๊ก) · หน้า Queue UI ไฮไลต์แถวรอส่งให้เห็นว่าแถว
  ไหนจะส่งเอง (เขียว) / ต้องกดส่ง (ส้ม) / ไม่มีเวลาสั่งยา (เทา)
- **ห้ามทดสอบด้วยการแก้ status=0 เฉยๆ** — ไม่เปลี่ยนเวลาที่ใช้ตัดสิน ถ้าแถวสั่งยานอกช่วงจะไม่ส่ง
  (ถูกต้องตามดีไซน์) ต้องตั้ง `rx_at` ให้อยู่ในช่วงด้วย หรือตั้งช่วงให้ครอบเวลานั้น
- **คอลัมน์ `rx_at` มาจาก `db_migrate.php` (`ensure_missing_columns()`)** — ถ้า log ของ worker ขึ้น
  `✗ ไม่มีคอลัมน์ had_queue.rx_at` แปลว่า migrate ไม่ผ่าน ให้กด Setup MedAlert_DB หรือรัน
  `php db_migrate.php` (ระหว่างนั้น worker ยังทำงานด้วย `created_at` ไม่เงียบ)
- **Cron ไม่ถูกแตะ** ยังวิ่งทุก 5 นาที 24 ชม. เหมือนเดิม เพราะการแก้ scheduled task
  ต้องใช้ UAC ซึ่งหน้าเว็บสั่งไม่ได้ — worker กั้นตัวเองแทน (เหตุผลเต็มใน `docs/adr/0005`,
  `docs/adr/0004`, `docs/adr/0003` เดิม)
- **default = ปิด = ส่ง 24 ชม. เหมือนเดิม** และ fail-open ทุกทาง (ไฟล์หาย/JSON เสีย/ค่าผิดรูป
  /`start == end` → ส่ง 24 ชม. ไม่ใช่เงียบ) — ระบบแจ้งเตือนทางการแพทย์ควรพลาดไปทาง "แจ้งเกิน"
- **ปุ่ม "ส่งซ้ำทันที" ไม่ถูกจำกัด** (คนละ path — อยู่ใน `had_queue_action.php`) แค่เตือนก่อนยืนยัน
- ถ้าจะทำโมดูลอื่นตาม: store เป็น module-keyed อยู่แล้ว เพิ่ม key ใน `ALERT_WINDOW_DEFAULTS`
  + ปุ่ม/modal ในหน้านั้น + gate รอบการเรียก `*_send_pending()` ของ worker (ตัดสินใจเองว่าจะเอา
  แบบ per-record ด้วยเวลาเกิดเหตุจริงจาก HOSxP ตาม ADR-0005 หรือจะ flush ทั้ง backlog ตาม ADR-0003 เดิม)

## 3c. กราฟแนวโน้ม (Case Trend) บนหน้าคิว

หน้าคิวทุกโมดูลมีการ์ดกราฟ (`partials/trend_card.php` + `assets/js/trend.js`) ดึงยอดจาก `case_trend_data.php`
ซึ่งนับจาก HOSxP ด้วย `sources/*` แล้วเก็บจำนวนต่อวันใน `case_trend_cache` (ดู `docs/adr/0006`)

- เพิ่มโมดูลใหม่: เพิ่มรายการใน `CASE_TREND_MODULES` และ case ใน `case_trend_count()` (`case_trend.php`)
- แก้ Source Query หรือ UNIQUE KEY ของคิว: ตรวจ `case_trend_count()` ด้วย และเพิ่ม `CASE_TREND_VERSION`
- ขั้นนี้ไม่เขียนคิวและไม่ส่งข้อความใด ๆ

## 4. Telegram Mirror — แยก path จาก MOPH, ไม่ครบทุก module

`telegram_mirror($module, $title, $row)` (`telegram_lib.php`) ถูกเรียกจากไฟล์
worker/ingest ของแต่ละโมดูลเอง **หลัง** ส่ง MOPH สำเร็จ — คนละ path จาก
`*_queue_action.php` (ปุ่ม resend ใน Queue UI **ไม่** mirror เข้า Telegram)

> ⚠️ **Known gap**: `had` และ `lab_hemato` (2 โมดูลล่าสุด) **ไม่เรียก `telegram_mirror()`
> เลย** — ต่างจากอีก 11 โมดูล ยังไม่ยืนยันว่าตั้งใจหรือหลุดตอนสร้าง ถ้าจะเพิ่ม mirror ให้
> 2 โมดูลนี้ ให้ทำตาม pattern เดียวกับ `covid_lib.php`/`dengue_ingest.php`

- ก่อนสงสัยว่า "ทำไม case จริงไม่ขึ้น Telegram": เช็ค `secrets/moph_keys.json` →
  `telegram.enabled` ต้องเป็น `true` ก่อน (ปุ่ม "ทดสอบส่ง" ในหน้า admin **ไม่เช็ค** flag นี้
  แต่ mirror จริงเช็ค) และอย่าสับสน `bot_id` กับ `chat_id`

## 5. Secrets & Credentials

- `secrets/*.json` (gitignored) เก็บ **token จริงของ production**: `moph_keys.json`
  (client/secret key ต่อโมดูล + Telegram bot token), `db_config.json` (DB credential จริง)
- **ห้ามทดสอบด้วยการยิง action ที่ส่ง Flex/LINE จริงเด็ดขาดโดยไม่ถามผู้ใช้ก่อน** — ต่อให้
  เป็นแค่ dev/debug ก็ห้าม เพราะ token เป็นของจริง กลุ่ม LINE จริงมีเจ้าหน้าที่จริงอยู่
- ถ้าจำเป็นต้องทดสอบเขียนไฟล์ secrets ใดๆ (เช่นหน้า `moph_keys_admin.php`) ต้องสำรองไฟล์
  จริงไว้นอก repo ก่อนเสมอ แล้ว diff/hash เทียบยืนยันว่าคืนค่าตรงเป๊ะหลังทดสอบเสร็จ

## 6. ระบบเวอร์ชัน — VERSION ต้อง bump ทุก commit ที่กระทบ รพ.

ทุก commit ที่มีผลกับสิ่งที่ deploy ไปแล้ว (โค้ด/schema/เอกสารที่ผู้ใช้เห็น) **ต้องอัปเดต
ไฟล์ `VERSION`** เป็นวันเวลาปัจจุบัน (`YYYY.MM.DD.HHMM`) พร้อมเพิ่มหัวข้อใน
`CHANGELOG.md` — ไม่งั้นปุ่ม "ตรวจสอบอัปเดต" ในระบบจะใช้งานไม่ได้

ทางเดินของการอัปเดต (ดู `docs/adr/0007`): ปุ่มใน `settings.php` (`assets/js/update.js`) → `system_update_action.php`
→ `wscript.exe` + `task/launch_detached.vbs` (ซ่อนหน้าต่าง) → `update.bat /silent` → `update.ps1` → `task/update_files.php`
(โหลดเฉพาะไฟล์ที่เปลี่ยน → สำรอง → วางทับ → คืนค่าเมื่อพัง, ตรรกะอยู่ใน `task/updater_lib.php`) → `db_migrate.php`
· หน้าเว็บอ่าน `logs/update_status.json` ผ่าน `system_update_status.php`

- `auth_guard.php` บังคับล็อกอินใหม่เมื่อ `VERSION` ไม่ตรงกับตอนล็อกอิน — endpoint ที่ต้องทำงานคร่อมการอัปเดต
  ต้อง `define('AUTH_ALLOW_STALE_VERSION', true)` ก่อน require
- ทุกรีลีสต้องเพิ่ม `<section class="rel" data-version="…">` ใน `docs/release-notes.html` ด้วย (การ์ด What's New,
  ป๊อปอัปก่อนอัปเดต และ badge ใช้ไฟล์นี้)
- ตัวอัปเดตไม่แตะ `secrets/` `logs/` และไม่ลบไฟล์บนเครื่องที่ไม่ใช้ git
- เครื่องที่ใช้ git และไม่อยู่กิ่ง `master` ถูกปฏิเสธ
- Windows: `proc_open` ฆ่า detached child ต้องใช้ wscript.exe+VBS · git checkout บางเครื่องทำ UTF-8 BOM ของ `.ps1`
  หาย `update.bat` จึงเขียน BOM กลับก่อนรัน · `update.bat` ถูกวางทับขณะรันอยู่ได้ ห้ามขยับตำแหน่งไบต์ของบรรทัด
  ก่อนการเรียก PowerShell

`update.ps1` ยังรีเฟรช CA certificate bundle (`curl.cainfo`/`openssl.cafile` ตาม php.ini
ของเครื่องนั้นๆ) จาก `https://curl.se/ca/cacert.pem` ให้อัตโนมัติทุกครั้งที่อัปเดต (best-effort,
สำรองไฟล์เดิมไว้ก่อนทับเสมอ, ไม่ throw ถ้าพลาด) — แก้ปัญหาที่เจอจริง: CA bundle ที่ติดมากับ
XAMPP ค้างวันที่ตั้งแต่ติดตั้ง ทำให้ root cert ใหม่ๆ (เช่นของ MOPHAlert) ขาดหายไป จน HTTPS
ทุกทางจาก PHP/cURL พังด้วย "unable to get local issuer certificate"

## 7. Security — สิ่งที่ต้องรักษาไว้ และงานค้าง

กติกาที่โค้ดต้องรักษา:
- ทุกหน้า/ทุก action require `auth_guard.php` · worker ที่ส่ง LINE require `worker_guard.php`
  (CLI ผ่านเลย, เว็บต้อง login + กดยืนยัน) · สคริปต์ CLI ล้วนต้องปฏิเสธการเปิดผ่านเว็บ
- CSRF token = `UI_ACTION_TOKEN` สุ่มต่อ session (กำหนดใน `auth_guard.php`) ห้ามตั้งค่าคงที่
  · action ที่ไม่ตรวจ token (import/ส่งรายตัว) พึ่ง cookie `SameSite=Lax` จาก `session_boot.php`
- เริ่ม session ผ่าน `session_boot.php` เท่านั้น
- `register.php` เปิดโดยไม่ login เฉพาะตอนยังไม่มีบัญชีเลย
- `pharm_lab_report.php` เปิดโดยไม่ login ได้เฉพาะลิงก์ที่เซ็นด้วย `app_secret()` อายุ 30 วัน
- `.htaccess` ที่ root ปิดการเปิด `secrets/`, `logs/`, สคริปต์และไฟล์ภายในผ่านเว็บ
  (ต้องใช้ `AllowOverride All` + mod_rewrite ซึ่งเป็นค่าปกติของ XAMPP) · `../_backup/` ถูกปิดโดย
  `db_migrate.php`
- ห้ามฝัง credential ในโค้ด — อ่านจาก `secrets/` เท่านั้น

งานค้าง (ต้องทำโดยผู้ดูแลระบบ ไม่ใช่แก้โค้ด):
- รหัสฐานข้อมูลที่เคยฝังใน `server.php` ยังอยู่ใน git history ของ repo สาธารณะ — ต้องเปลี่ยนรหัส
- คีย์/รหัสใน `secrets/` เคยเปิดอ่านผ่านเว็บได้ก่อนมี `.htaccess` — ควรออกคีย์ใหม่ถ้าเครื่อง
  เข้าถึงได้จากนอกกลุ่มผู้ดูแล

## 8. Checklist ก่อนเพิ่ม Alert Module ใหม่

1. เพิ่มแถวใน `moph_keys_admin.php`'s `$modules` array + [CONTEXT.md § Alert
   Modules](CONTEXT.md) + [docs/PROJECT-STRUCTURE.md](docs/PROJECT-STRUCTURE.md)
2. สร้างตาม naming convention: `sources/<mod>_source.php` (SELECT-only ต่อ HOSxP!) →
   `<mod>_queue.sql` → worker `.php` → `<mod>_queue_ui.php` → `<mod>_queue_action.php` →
   `flex_<mod>.php`
3. เพิ่ม default key/secret ใน `secrets/moph_keys.example.json` + mapping ใน
   `moph_keys_loader.php`
4. ตั้ง Task Scheduler จริง: เพิ่ม `.xml` ใน `task/` + ปุ่มใน `task/install_tasks.bat`
5. ถ้าต้องการ Telegram mirror: เรียก `telegram_mirror()` จาก worker หลัง MOPH ส่งสำเร็จ
   (ดู §4 — อย่าลืมแบบที่ `had`/`lab_hemato` ลืม)
6. ห้ามส่ง Flex/LINE จริงระหว่างทดสอบโดยไม่ถามก่อน (ดู §5)
7. bump `VERSION` + `CHANGELOG.md` ตอน commit (ดู §6)
