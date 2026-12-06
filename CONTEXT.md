# MedAlert

ระบบแจ้งเตือนทางการแพทย์สำหรับ รพ.เชียงกลาง ดึงข้อมูลผู้ป่วยจาก HOSxP แล้วยิง LINE Flex Message ผ่าน MOPH Alert API มี 13 โมดูลแจ้งเตือนตามกลุ่มโรค/สิทธิ์ผู้ป่วย

## Language

**MedAlert**:
ชื่อระบบแจ้งเตือนทางการแพทย์นี้โดยรวม ครอบคลุมทุกโมดูล เริ่มต้นจาก Fracture Alert Module เป็นโมดูลแรก
_Avoid_: Fall Risk Alert, HR-CENTER, HR-CENTER 4.0

**Alert Module**:
หน่วยแจ้งเตือนอิสระหนึ่งกลุ่มโรค/สิทธิ์ผู้ป่วย (เช่น Fracture, Accident, COVID) รับผิดชอบ Ingest + Send cycle ของตัวเอง
_Avoid_: alert, worker, โมดูล

**Ingest**:
ขั้นตอนแรกของ Alert Module — ดึงข้อมูลผู้ป่วยจาก HOSxP แล้วเก็บลง Queue
_Avoid_: import, sync, fetch

**Send**:
ขั้นตอนที่สองของ Alert Module — อ่านรายการจาก Queue แล้วยิง Flex Message ไป MOPH Alert
_Avoid_: deliver, notify, dispatch

**Queue**:
ตาราง database ที่พักข้อมูลผู้ป่วยระหว่าง Ingest กับ Send แต่ละ Alert Module มี Queue ของตัวเอง (เช่น fracture_queue, accident_queue)
_Avoid_: ตารางรอส่ง, buffer, staging table

**Worker**:
ไฟล์ PHP ที่รัน Ingest + Send ครบวงจรในไฟล์เดียว ถูกเรียกผ่าน .bat และ Task Scheduler โดยอัตโนมัติ
_Avoid_: script, runner, bot

**HOSxP**:
ระบบ HIS (Hospital Information System) ของ รพ.เชียงกลาง เป็นแหล่งข้อมูลผู้ป่วยต้นทางที่ MedAlert ดึงข้อมูลในขั้นตอน Ingest MedAlert มองเป็นแหล่งข้อมูลฝั่งอ่านอย่างเดียว ไม่เขียนกลับ
_Avoid_: HIS, ฐานข้อมูลโรงพยาบาล, database โรงพยาบาล

**MedAlert_DB**:
ฐานข้อมูลของระบบ MedAlert เอง แยกก้อนออกจาก HOSxP เก็บเฉพาะตารางที่ระบบสร้างและเขียนเอง ได้แก่ users และ Queue ทั้งหมด เป็น datastore เดียวที่ MedAlert มีสิทธิ์เขียน (อ่าน-เขียน) ส่วน HOSxP เป็นแหล่งข้อมูลอ่านอย่างเดียว
_Avoid_: System Store, App DB, ฐานข้อมูลระบบ, local DB

**MOPHAlert**:
บริการ API ของกระทรวงสาธารณสุขที่รับ Flex Message แล้วส่งต่อผ่าน LINE ไปยังกลุ่มเป้าหมาย เป็นช่องทาง Send เดียวของ MedAlert
_Avoid_: MOPH Alert, LINE Notify, MOPH API, LINE API

**Flex Message**:
รูปแบบข้อความ LINE ที่ MedAlert ใช้แจ้งเตือน สร้างจาก flex_*.php library ของแต่ละ Alert Module
_Avoid_: การ์ดแจ้งเตือน, LINE message, notification card

**Flex Theme**:
อัตลักษณ์ภาพประจำ Alert Module หนึ่งของ Flex Message — สี gradient หัวการ์ด, สี accent, ข้อความหัว/ป้ายความด่วน, footer และ icon watermark ที่เจ้าหน้าที่แก้เองได้ผ่านหน้า "ปรับแต่ง Flex Message" โดยไม่แตะโค้ด (เก็บใน secrets/flex_themes.json)
_Avoid_: สกิน, template, สีการ์ด

**Token Key**:
คู่ Client Key + Secret Key ที่ใช้ authenticate กับ MOPHAlert แต่ละ Alert Module มี Token Key แยกของตัวเองเก็บใน secrets/moph_keys.json หากโมดูลใดไม่มี Token Key กำหนดไว้จะ fallback ไปใช้ Default Key แทน
_Avoid_: API Key, credential, MOPH Key, Client Key, Secret Key

**Default Key**:
Token Key สำรองที่ใช้เมื่อ Alert Module ไม่มี Token Key เป็นของตัวเอง กำหนดไว้ใน secrets/moph_keys.json ใต้ key "default"
_Avoid_: fallback key, master key, global key

**UI Action Token**:
Token ป้องกัน CSRF สำหรับฟอร์ม bulk action (ส่งซ้ำ/Requeue/ล้าง error) ในหน้า Queue UI แต่ละ Alert Module มี UI Action Token เป็นของตัวเอง แยกวัตถุประสงค์จาก Token Key โดยสิ้นเชิง — คนละเรื่องกัน (Token Key ใช้ authenticate กับ MOPHAlert)
_Avoid_: CSRF token, form token, Token Key

**Resend**:
การส่ง Flex Message ซ้ำสำหรับ Queue item ที่ยังไม่สำเร็จ มี Cooldown และจำนวนครั้งสูงสุดที่กำหนดต่อ Alert Module
_Avoid_: retry, re-notify, re-send

**Alert Group**:
กลุ่ม LINE ที่สร้างขึ้นสำหรับรับการแจ้งเตือนของ Alert Module หนึ่ง ๆ โดยเฉพาะ แต่ละ Alert Group ผูกกับ Token Key ของตัวเอง
_Avoid_: ผู้รับ, recipient, LINE channel, subscriber

**Cron**:
กลไกรัน Worker อัตโนมัติตามเวลาที่กำหนด ใช้งานผ่าน Windows Task Scheduler + .bat file
_Avoid_: Task Scheduler, scheduler, cronjob, automation

**Pending**:
สถานะ Queue item ที่ยังไม่ได้ส่ง (status=0) รอ Worker มาประมวลผลในรอบถัดไป
_Avoid_: รอส่ง, ใหม่, queued, unprocessed

**Sent**:
สถานะ Queue item ที่ส่ง Flex Message ไป MOPHAlert สำเร็จแล้ว (status=1)
_Avoid_: ส่งแล้ว, done, completed, delivered

**Condition**:
เกณฑ์คัดกรองผู้ป่วยในขั้นตอน Ingest ของแต่ละ Alert Module เช่น ICD-10 code, ประเภทสิทธิ์ผู้ป่วย (pttype), หรือ lab item code
_Avoid_: criteria, filter, เงื่อนไขคัดกรอง, rule

**Alert Window**:
ช่วงเวลาในหนึ่งวันที่ Alert Module ได้รับอนุญาตให้ Send (เช่น 16:30-08:00 ซึ่งข้ามเที่ยงคืน) ภาษาไทยใช้ว่า "ช่วงเวลาแจ้งเตือน" ตามชื่อปุ่มในหน้า Queue UI เป็นนโยบายของขั้น Send ล้วน ๆ คนละเรื่องกับ Condition ซึ่งเป็นเกณฑ์คัดกรองผู้ป่วยในขั้น Ingest จึงเก็บแยกไฟล์ที่ secrets/alert_windows.json — นอกช่วงเวลา Ingest ยังทำงานตามปกติ รายการจึงค้างเป็น Pending **เฉพาะรายการที่ Rx Time (เวลาของวัน) ตกอยู่ในช่วงเวลาเท่านั้นที่ถูก auto-send — รายการที่ Rx Time ตกนอกช่วง จะค้าง Pending ตลอดไปไม่มีวันไหลออกเองแม้หน้าต่างจะเปิดในรอบถัดไปก็ตาม ต้องสั่งส่งเองเท่านั้น** เทียบเฉพาะเวลาของวัน ไม่สนวันที่ (ดู ADR-0005 ซึ่ง supersede ADR-0004/0003 เดิม) ไม่มีผลกับการสั่งส่งเองจากหน้า Queue UI ค่าเริ่มต้นคือปิด = ส่งตลอด 24 ชม. ปัจจุบันมีเฉพาะ HAD Alert
_Avoid_: Condition, ช่วงส่ง, เวลาส่ง, schedule, quiet hours, time window, ไหลออกเมื่อหน้าต่างเปิด (คำเก่า ใช้ก่อน ADR-0004 — ผิดแล้ว)

**Rx Time**:
เวลาที่สั่ง/จ่ายยารายการนั้นจริงตามที่บันทึกใน HOSxP ใช้เป็นตัวตัดสินว่ารายการ "เกิด" ในช่วง Alert Window หรือไม่ ถ้ายาตัวเดิมถูกจ่ายหลายครั้งในวันเดียว (ซึ่งถูกรวมเป็นรายการเดียวในคิว) ให้ถือเวลาล่าสุด ถ้าไม่มีข้อมูลเวลาจาก HOSxP ให้ใช้เวลาที่รายการเข้าคิวแทน — ไม่ใช่เวลาที่รายการเข้าคิว ซึ่งช้ากว่าเวลาจริงเสมอ และช้าเป็นชั่วโมงได้เมื่อ worker หรือฐานข้อมูลหยุดทำงาน
_Avoid_: created_at, เวลาเข้าคิว, วันที่รับยา (= วันที่เท่านั้น ไม่มีเวลา)

**Source Query**:
คำสั่ง SQL SELECT ที่ implement การอ่านข้อมูลจาก HOSxP ในขั้น Ingest ของ Alert Module หนึ่ง เป็นตัวแทนของ Condition ในรูป SQL มี provider เดียวต่อ module (รวมศูนย์ ไม่ copy ซ้ำหลายไฟล์) และเลือกภาษา SQL ตาม engine ของ HOSxP ที่เชื่อมอยู่ (MySQL V3 หรือ PostgreSQL XE4)
_Avoid_: ingest query, select query, HOSxP query, source select

**Case Trend**:
แนวโน้มจำนวนรายการที่เข้าเกณฑ์ Condition ของ Alert Module หนึ่ง ตามช่วงเวลา นับจาก HOSxP ตามวันที่ทางคลินิก ไม่ใช่จาก Queue จึงไม่ขึ้นกับว่า Ingest หรือ Send ได้ทำงานในช่วงนั้นหรือไม่ หนึ่งหน่วยนับเท่ากับหนึ่ง Queue item ของโมดูลนั้น (เช่น HAD = ผู้ป่วย+ยา+วัน) ตัวเลขข้ามโมดูลจึงไม่นำมารวมหรือเทียบกันตรง ๆ
_Avoid_: สถิติการส่ง, จำนวนแจ้งเตือน, ยอดคิว

**Test**:
Mode รัน Worker โดยแสดงผลเท่านั้น ไม่บันทึก Queue และไม่ส่ง Flex Message จริง (--dry-run flag)
_Avoid_: dry run, preview, simulate, ทดสอบ

**Queue UI**:
หน้าเว็บสำหรับดูและจัดการ Queue ของแต่ละ Alert Module ประกอบด้วย *_queue_ui.php (แสดงผล) และ *_queue_action.php (รับ action จากผู้ใช้)
_Avoid_: Dashboard, หน้าจัดการ, admin panel

**What's New**:
ประกาศสรุปสิ่งที่เปลี่ยนในแต่ละเวอร์ชันของ MedAlert เขียนด้วยภาษาของผู้ใช้งาน แต่ละข้อมีประเภท (ใหม่ / ปรับปรุง / แก้ไข) และคำอธิบายสั้น แสดงแก่ผู้ใช้ก่อนอัปเดตและหลังล็อกอิน คนละเรื่องกับ CHANGELOG ซึ่งเป็นบันทึกเชิงเทคนิคสำหรับผู้พัฒนา
_Avoid_: Changelog, Release Note, ข่าวประกาศ

**Date Range**:
ช่วงวันที่ที่ใช้ดึงข้อมูลผู้ป่วยจาก HOSxP ในขั้นตอน Ingest กำหนดเป็น start/end date หรือจำนวนวันย้อนหลัง
_Avoid_: lookback, lookback period, ช่วงเวลาย้อนหลัง

**Cooldown**:
ระยะเวลาขั้นต่ำที่ต้องรอระหว่าง Resend แต่ละครั้งของ Queue item เดียวกัน กำหนดเป็นนาที
_Avoid_: interval, delay, wait time, throttle

**Fracture**:
Alert Module แรกของ MedAlert แจ้งเตือนผู้ป่วยอายุ ≥60 ที่มี ICD-10 W-codes หรือ S-codes (หกล้มกระดูกหัก) คำนี้ใช้แทน "Fall Risk" ได้เลย
_Avoid_: Fall Risk, Fall Risk Alert

**Provincial Dashboard**:
หน้าเว็บสาธารณะระดับจังหวัดที่รวมยอด Provincial Count จากทุก รพ. ที่ใช้ MedAlert แสดงเป็นสถิติและแนวโน้มเท่านั้น ไม่มีข้อมูลรายบุคคล คนละเรื่องกับ Queue UI และ Case Trend ซึ่งเป็นของ รพ. แต่ละแห่ง
_Avoid_: Dashboard รวม, dashboard จังหวัด, Queue UI

**Provincial Count**:
หน่วยนับของ Provincial Dashboard ได้แก่จำนวนผู้ป่วยไม่ซ้ำ อายุ ≥60 ปี ที่มี pdx เป็นกระดูกหักกลุ่มที่กำหนด (S72/S52/S42/S22/S32 ตามชุดของ Fracture) ต่อเดือน ต่อ รพ. ที่รักษา แยกตามอำเภอที่อยู่ของผู้ป่วย (ที่อยู่นอกจังหวัดรวมเป็น "นอกจังหวัด") และแยกเพิ่มตาม รพ.สต. ที่รับผิดชอบผู้ป่วยตามที่ รพ. บันทึกไว้ (ผู้ป่วยที่ไม่มี รพ.สต. รับผิดชอบไม่นับในส่วนนี้) นับเฉพาะที่ รพ. แรกที่ผู้ป่วยไปถึง โดย visit ที่รับส่งต่อเข้ามาจะไม่นับ เพื่อไม่ให้เหตุการณ์เดียวถูกนับซ้ำข้าม รพ. ผู้ป่วยที่มาหลาย visit ในเดือนเดียวกันนับเป็น 1 คน โดยใช้ลักษณะ (ตำแหน่งกระดูก อายุ ที่อยู่) จาก visit แรกในเดือนนั้น ใช้นิยามกลางเดียวทั้งจังหวัดที่ รพ. แก้เองไม่ได้ จึงไม่เท่ากับ Case Trend หรือจำนวนรายการในคิวของ Fracture ซึ่งนับเป็น visit, ใช้ Condition ที่แต่ละ รพ. แก้ได้ และรวมการหกล้มที่ไม่มีกระดูกหัก (W00–W19)
_Avoid_: ยอด Fracture (กำกวม), จำนวน visit, Case Trend

**Referral-in Count**:
จำนวนผู้ป่วยไม่ซ้ำตามนิยามเดียวกับ Provincial Count แต่เป็นรายที่ รพ. รับส่งต่อเข้ามา แสดงภาระงานของ รพ. แม่ข่าย ไม่นำไปรวมกับ Provincial Count เพราะรายเหล่านี้ถูกนับแล้วที่ รพ. แรก
_Avoid_: ยอดรวม รพ., ภาระงานรวม

**Participating Hospital**:
รพ. ที่ใช้ MedAlert และได้รับ Report Key แล้ว จึงส่ง Provincial Count ขึ้น Provincial Dashboard ได้ เริ่มต้นเฉพาะจังหวัดน่าน และยังไม่ครบทุกอำเภอ พื้นที่ที่ไม่มี Participating Hospital คือ "ไม่มีข้อมูล" ไม่ใช่ "ศูนย์ราย"
_Avoid_: รพ. ลูกข่าย, สมาชิก, รพ. ทั้งหมด

**Report Key**:
คีย์ที่ สสจ. ออกให้ รพ. หนึ่งแห่งเพื่อส่งยอดขึ้น Provincial Dashboard คีย์หนึ่งผูกกับรหัสสถานพยาบาลหนึ่งแห่งที่ฝั่งรับ ใช้แสดงตัวว่ายอดมาจาก รพ. ไหน คนละเรื่องกับ Token Key ที่ใช้ส่งข้อความผ่าน MOPHAlert
_Avoid_: Token Key, API Key, คีย์จังหวัด

## Alert Modules

13 โมดูลแจ้งเตือนของ MedAlert แต่ละโมดูลมีชื่อในโค้ดและชื่อที่ใช้เรียกในทีม:

| ชื่อในโค้ด | ชื่อที่ใช้เรียก | กลุ่มผู้ป่วย |
|---|---|---|
| `fracture` | Fracture | ผู้ป่วยอายุ ≥60 หกล้ม/กระดูกหัก (W-codes, S-codes) |
| `accident` | พ.ร.บ. | ผู้ป่วยสิทธิ์ พ.ร.บ./ประกันสังคมต่างจังหวัด (pttype 33/35/36/39) |
| `covid` | COVID | ผู้ป่วย COVID-19 |
| `drug` | เสี่ยงกินยาอันตราย | ผู้ป่วยที่ได้รับยากลุ่มเสี่ยง |
| `pharm_lab` | LabAlert | ผลแล็บที่ต้องแจ้งเตือนเภสัชกร |
| `lab_hemato` | Hematocrit Alert | ผู้ป่วยผล Hematocrit (ค่าโลหิตเข้มข้น) เข้าเกณฑ์วิกฤต |
| `had` | HAD Alert | ผู้ป่วยที่ได้รับยากลุ่มเสี่ยงสูง (High-Alert Drug) |
| `dengue` | ไข้เลือดออก | ผู้ป่วยไข้เลือดออก |
| `lepto` | Lepto | ผู้ป่วย Leptospirosis |
| `scrub` | Scrub | ผู้ป่วย Scrub Typhus |
| `sexual` | ถูกล่วงละเมิด | ผู้ป่วยถูกล่วงละเมิดทางเพศ |
| `patient` | จิตเวช | ผู้ป่วยจิตเวชและกลุ่มอื่น ๆ |
| `drugs_alert` | Drug Alert | ผู้ป่วยที่ได้รับยาในรายการเฝ้าระวังที่เภสัชเลือกเอง (ค้นจาก drugitems ผ่านหน้าเว็บ ไม่มี default ฝังไว้) |
