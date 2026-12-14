# อิ่มดี · QR Self-Ordering (SQL Server POS Integration)

ระบบเว็บแอปพลิเคชันสำหรับสั่งอาหารผ่าน QR Code พัฒนาด้วย PHP 8.5, HTML5, Tailwind CSS, Alpine.js และ SweetAlert2 เชื่อมต่อโดยตรงกับฐานข้อมูล Microsoft SQL Server ของระบบ POS ร้านอาหาร

## เปิดใช้งาน

ใน PowerShell ที่โฟลเดอร์โปรเจกต์:

```powershell
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8080 -t public config/router.php
```

ทดสอบการทำงานหลักด้วย `composer test:smoke` ชุดนี้รันกรณีที่เลือกจากชุดเดิมและทดสอบรายงานการเงินเพิ่มเติม โดยใช้ข้อมูลจำลองสำหรับฐานข้อมูลและโฟลเดอร์ชั่วคราวสำหรับรูปภาพ จึงไม่สร้างบิลหรือตัดสต็อกใน POS จริง ชุดนี้ตรวจระดับบริการและ API บางส่วน ไม่ใช่การทดสอบตั้งแต่เบราว์เซอร์ถึงฐานข้อมูลจริง ใช้ `composer test` เพื่อรันชุดเดิมทั้งหมด

- **สแกน QR Code ตามเลขที่บิล (`Fn_Doc_No`)**:
  - บิลเปิดอยู่ (`Doc_Sts = 0` พร้อมสั่งอาหาร): `http://127.0.0.1:8080/?Fn_Doc_No=68005642`
  - บิลออกใบเสร็จแล้ว (`Doc_Sts = 1` ปิดบิลแล้ว): `http://127.0.0.1:8080/?Fn_Doc_No=68005643`
  - บิลยกเลิก (`Doc_Sts = 3` ยกเลิกบิล): `http://127.0.0.1:8080/?Fn_Doc_No=68005641`
- **เข้าใช้งานตามหมายเลขโต๊ะ (`table`)**:
  - โต๊ะ 2: `http://127.0.0.1:8080/?table=2`
  - โต๊ะ 12: `http://127.0.0.1:8080/?table=12`

## คุณสมบัติและการเชื่อมต่อฐานข้อมูล SQL Server

1. **ตรวจสอบสถานะบิลเมื่อสแกน QR Code (`Fnt_Header`)**:
   - ค้นหาบิลตาม SQL:
     `SELECT * FROM Fnt_Header b WHERE b.Fn_Doc_No = '$Fn_Doc_No' AND b.Doc_Sts = 0 AND b.Branch_ID = '001'`
   - **`Doc_Sts = 0` (เปิดบิล)**: อนุญาตให้สั่งอาหารได้ตามปกติ
   - **`Doc_Sts = 1` (ออกใบเสร็จแล้ว)**: บิลปิดแล้ว แจ้งเตือนและล็อกไม่ให้สั่งอาหารเพิ่ม แต่สามารถเปิดดูประวัติรายการอาหารที่สั่งในบิลได้
   - **`Doc_Sts = 3` (ยกเลิก)**: บิลถูกยกเลิก แจ้งเตือนให้ติดต่อพนักงาน
2. **เชื่อมต่อกับฐานข้อมูล SQL Server จริง (`192.168.2.4` / `DBFood`)**:
   - ใช้ไดรเวอร์ `ODBC Driver 18 for SQL Server` ร่วมกับโมดูล PHP `pdo_odbc`
   - รองรับตัวอักษรภาษาไทยสมบูรณ์แบบ (ถอดรหัส `varbinary` / `UTF-16LE` และแปลงเป็น Hex Literal ป้องกันปัญหาตัวอักษรเพี้ยนเป็น `?`)
3. **โหลดหมวดหมู่และรายการอาหารจริงจากตาราง `Trade` และ `Type`**:
   - ดึงหมวดหมู่จากตาราง `Type` (10 หมวดหมู่)
   - ดึงรายการอาหารทั้งหมด 53 รายการจากตาราง `Trade` (`Trade_ID`, `Trade_Name`, `Sale_Price`, `Unit_Name`, `Food_Type`, `Link_Part_image`)
   - เรียงลำดับตามรหัส `Trade_ID` และผูกหมวดหมู่ตามรหัสหมวดหมู่ 3 หลักแรกอัตโนมัติ (เช่น `001xxxx` อาหารจานหลัก, `008xxxx` กาแฟ)
   - แสดงหน่วยนับจริงตามตาราง (`Unit_Name`: จาน, ถ้วย, แก้ว) บนการ์ดเมนูและหน้ารายละเอียดอาหาร
4. **ส่งออเดอร์เข้า POS และตัดสต็อกสินค้าอัตโนมัติ**:
   - สร้างเลขที่บิลอัตโนมัติจาก `PBM_CTRL` (`PB_RUN_CD = 'FIN'`) หากยังไม่มีบิลเปิด
   - บันทึกรายการที่ส่งลง `Fnt_Detail` ด้วย `Food_Que_STS = 'W'` เว็บแสดงว่ารอยืนยันออเดอร์ และเมื่อ POS เปลี่ยนเป็น `P` จะแสดงว่าส่งเข้าครัวแล้ว
   - ตัดสต็อกในตาราง `Trade` ทันทีเมื่อส่งออเดอร์:
     `UPDATE Trade SET Qty = Qty - '$Qty_Cut_Stock' WHERE (Trade_ID = '$Trade_ID') OR (Group_Pro = '$Group_Pro' AND Group_Pro <> '')`
   - **บันทึกลงตารางความเคลื่อนไหวสต็อก `Movement`**:
     ลงรายการ `Reference = 'ขาย-web'`, `Pay_Qty`, `Cost_Price`, `Balance_Qty`
   - **ตัดวัตถุดิบและส่วนประกอบอาหาร (`Product_Ingredient`)**:
     - ค้นหาวัตถุดิบของเมนูอาหารจาก `Product_Ingredient`
     - ตัดยอดวัตถุดิบใน `Trade`: `UPDATE Trade SET Qty = Qty - '$QtyRaw' WHERE Branch_Id = '001' AND Trade_ID = '$Trade_ID_Raw'`
     - บันทึกความเคลื่อนไหวลงตาราง `Movement`: `Reference = 'ตัดRAW-web'`, `Trade_id = '$Trade_ID_Raw'`, `Pay_Qty = '$QtyRaw'`, `Cost_Price`, `Sale_Price`, `Balance_Qty`
   - คำนวณยอดรวมและภาษีมูลค่าเพิ่ม 7% (VAT) ลง `Fnt_Header`
   - การส่งออเดอร์และการตัดสต็อกอยู่ใน transaction เดียวกัน หากเกิดข้อผิดพลาดจะ rollback
5. **ดูประวัติการสั่งอาหารจริง**:
   - ดึงรายการที่สั่งจริงจาก `Fnt_Detail` ของบิลปัจจุบัน และจัดกลุ่มตามรอบการสั่ง
6. **สลับโหมดการทำงานได้ง่ายใน `.env`**:
   - `POS_MODE=live` : เชื่อมต่อระบบ POS SQL Server จริง
   - `POS_MODE=demo` : ทำงานแบบโหมดทดลองในเบราว์เซอร์

## เลือกเมนูขายดีและมาแรงเอง

พนักงานเลือกได้ที่หน้าจัดการเมนู (`/staff/menus/`) ไม่จำกัดจำนวน แสดงเฉพาะรายการที่เลือก โดยเรียงตามยอดสั่ง หากไม่เลือก หมวดนั้นจะไม่แสดง ค่าที่เลือกเก็บในไฟล์ `storage/menu-picks/picks.json` ไม่ต้องสร้างตารางในฐานข้อมูล บัญชี PHP ต้องเขียนโฟลเดอร์ `storage` ได้

เมื่อรันด้วย Docker ให้ต่อ volume ที่ `storage` เพื่อไม่ให้ค่าที่เลือก รูปที่อัปโหลด และ audit log หายเมื่อสร้าง container ใหม่:

```powershell
docker run -d --name foodorder -p 127.0.0.1:8080:80 --env-file .env -v foodorder-storage:/var/www/html/storage foodorder
```

## โครงสร้างโปรเจกต์

```text
service-ordering/
├── .htaccess                 # กฎ Rewrite หลัก และป้องกันการเข้าถึงโฟลเดอร์ภายใน
├── web.config                # คอนฟิก IIS URL Rewrite
├── composer.json             # จัดการ dependencies ของ PHP
├── app/                      # Backend Logic ตามสถาปัตยกรรม MVC
│   ├── Controllers/          # ตัวควบคุมคำขอ (main, staff, auth, bill, menu, order ฯลฯ)
│   ├── Database/             # การเชื่อมต่อฐานข้อมูล SQL Server (db.php)
│   ├── Middlewares/          # ตัวกรองสิทธิ์ เช่น ตรวจสอบเซสชันพนักงาน (staff-access.php)
│   ├── Security/             # ความปลอดภัย เซสชัน และ rate limiter
│   ├── Services/             # Business Logic สำหรับบิล โต๊ะ เมนู ออเดอร์
│   └── Views/                # แม่แบบหน้าจอ HTML (app.php, tables.php, staff.php, food-images.php)
├── config/                   # ไฟล์ตั้งค่าระบบ ฐานข้อมูล และ development router
├── database/migrations/      # ไฟล์ migration สำหรับตรวจสอบและเตรียมฐานข้อมูล
├── docs/                     # เอกสารระบบ (README.md, design.md, Agent.md)
├── public/                   # Public Web Root (ไฟล์ที่เปิดเผยผ่านเว็บ)
│   ├── .htaccess             # Apache Rewrite สำหรับ Clean URLs และเส้นทางพนักงาน
│   ├── index.php             # Front Controller หลักของระบบ
│   ├── manifest.php          # PWA Manifest
│   ├── sw.js                 # Service Worker สำหรับ PWA และโหมดออฟไลน์
│   ├── offline.html          # หน้าจอแสดงเมื่อไม่มีการเชื่อมต่อเครือข่าย
│   ├── api/                  # Entry points ของ API (ส่งต่อไปยัง routes/api.php)
│   ├── assets/               # Static assets (css, js, images, fonts, vendor)
│   └── staff/                # หน้าสำหรับพนักงาน (ต้องผ่านการล็อกอิน)
│       ├── index.php         # หน้าหลักพนักงาน (Staff Portal: /public/staff/)
│       ├── menus/            # จัดการรายการอาหารและรูปภาพ (/public/staff/menus/)
│       └── tables/           # หน้ารวมโต๊ะและสั่งอาหาร (/public/staff/tables/)
│           └── .htaccess     # Rewrite สำหรับ /public/staff/tables/{bill}
├── routes/                   # ตารางกำหนดเส้นทาง URL
│   ├── web.php               # เส้นทางหน้าเว็บ (Customer, Staff)
│   └── api.php               # เส้นทาง API ทั้งหมด
├── storage/                  # ไฟล์อัปโหลด (รูปสินค้า), แคช และ rate limiter
└── tests/                    # ชุดทดสอบอัตโนมัติ (Pest / PHPUnit)
```

### รูปแบบเส้นทาง URL (Routing Structure)

- **ฝั่งลูกค้า (Customer)** — สแกน QR Code เข้าตรงตามเลขบิล ไม่ต้องล็อกอิน ระบบดึงโต๊ะให้อัตโนมัติ:
  - เมนูอาหาร: `http://localhost/service-ordering/public/{bill}#menu` (เช่น `.../public/68005654#menu`)
  - ตะกร้าสินค้า: `http://localhost/service-ordering/public/{bill}#cart`
  - ประวัติการสั่ง: `http://localhost/service-ordering/public/{bill}#history`
- **ฝั่งพนักงาน (Staff)** — มีระบบตรวจสอบสิทธิ์และเซสชัน (บังคับล็อกอิน):
  - หน้าหลักพนักงาน (Portal): `http://localhost/service-ordering/public/staff/`
  - หน้ารวมโต๊ะ (Table Selector): `http://localhost/service-ordering/public/staff/tables/`
  - สั่งอาหารตามโต๊ะ/บิล: `http://localhost/service-ordering/public/staff/tables/{bill}#menu`
  - จัดการเมนูและรูปอาหาร: `http://localhost/service-ordering/public/staff/menus/`

> **หมายเหตุ XAMPP / IIS**: หากตั้งค่า Web Root ของ Apache หรือ IIS ชี้ตรงไปยังโฟลเดอร์ `public/` โดยตรง ส่วนของ `/public/` จะถูกตัดออกจาก URL ได้โดยอัตโนมัติ และควรเปิดใช้งาน `mod_rewrite` เสมอ เพื่อให้การแมปเส้นทาง Clean URLs ทำงานได้อย่างสมบูรณ์

หน้าเว็บและ API ใช้ `public/index.php` เป็น front controller เพียงจุดเดียว โดยเส้นทางเดิม เช่น `api/auth.php`, `staff/` และ `staff/menus/` ต้องอาศัย Apache mod_rewrite หรือ IIS URL Rewrite Module ส่ง request เข้า `index.php` ไฟล์ static และ manifest ถูกส่งโดยเว็บเซิร์ฟเวอร์โดยตรง การตรวจ Origin และ CSRF อยู่ใน middleware สำหรับ API และการตรวจสิทธิ์อยู่ใน Controller

ลิงก์บิลลูกค้ารองรับ `/{hash}` และ `/{เลขบิล}` ส่วนพนักงานใช้ `/staff/tables/{hash}` หรือ `/staff/tables/{เลขบิล}` โดยต้องเข้าสู่ระบบก่อน ระบบค้น hash จาก `Fnt_Header.Fn_Qrcode_Order` ภายในสาขาที่กำหนด และใช้ hash เป็น URL เริ่มต้นเมื่อเปิดหรือเลือกโต๊ะ หากบิลเดิมไม่มี hash จะใช้เลขบิล สูตร hash คำนวณจากเลขบิลและไม่ใช่ token ลับสำหรับยืนยันสิทธิ์

สำหรับ IIS ต้องติดตั้ง URL Rewrite Module เพื่อใช้ทุกเส้นทางที่ไม่ใช่ไฟล์ static ไฟล์ `public/web.config` กำหนดกฎเทียบกับโฟลเดอร์ public ทั้งนี้ต้องตรวจ handler PHP, สิทธิ์ storage และทดสอบการ rewrite บนเซิร์ฟเวอร์จริง
ติดตั้งเป็น PWA

เว็บไซต์มี manifest, ไอคอนสำหรับ Android/iOS และ service worker สำหรับแสดงหน้าแจ้งเตือนเมื่อไม่มีเครือข่าย โดยไม่แคชข้อมูลบิล เซสชัน ตะกร้า หรือ API สั่งอาหาร

- ทดสอบบนเครื่องพัฒนาผ่าน `http://localhost:8080` หรือ `http://127.0.0.1:8080`
- สำหรับมือถือและแท็บเล็ตที่เข้า IIS ผ่านเครือข่าย ต้องใช้ HTTPS ที่อุปกรณ์เชื่อถือได้และตรงกับชื่อหรือ IP ที่เข้าถึง เช่น `https://ชื่อเซิร์ฟเวอร์:พอร์ต/` การใช้ `http://192.168.2.4:8086` จากอุปกรณ์อื่นไม่ใช่ secure context สำหรับ service worker
- ติดตั้งผ่านเมนูเบราว์เซอร์: บน iPhone/iPad ใช้ Safari → แชร์ → เพิ่มไปยังหน้าจอโฮม; บน Android/คอมใช้เมนูติดตั้งหรือเพิ่มไปยังหน้าจอโฮมตามเบราว์เซอร์
- เมื่อนำขึ้น IIS ให้คัดลอก `manifest.php`, `sw.js`, `offline.html`, `assets/js/pwa.js` และไอคอน `assets/images/pwa-*.png` ไปพร้อมโปรเจกต์ และให้ PHP handler ทำงานกับ `manifest.php`
- แอปที่เปิดจากไอคอนเริ่มที่หน้าเริ่มต้นของระบบ ไม่ผูกกับ QR หรือเลขบิลที่เคยสแกน ลูกค้ายังใช้ QR เพื่อเข้าบิลที่ถูกต้อง

ปุ่ม TH/EN เปลี่ยนเฉพาะข้อความของเว็บไซต์และจำภาษาที่เลือกในเบราว์เซอร์ ชื่ออาหาร หมวดหมู่ รายละเอียดจาก POS และหมายเหตุที่ลูกค้ากรอกยังแสดงตามข้อมูลต้นฉบับ แก้คำแปล UI ได้ใน `public/assets/js/translations.js`

## Build Tailwind

ใช้ Tailwind CSS CLI **4.1.18** จาก official release ที่ https://github.com/tailwindlabs/tailwindcss/releases/tag/v4.1.18 หรือแพ็กเกจ `@tailwindcss/cli` เวอร์ชันเดียวกัน

```powershell
& './storage/development/tools/tailwindcss.exe' -i './public/assets/css/tailwind-input.css' -o './public/assets/css/tailwind.css' --minify
```

`storage/development/tools/` เป็น build tool เฉพาะเครื่องที่ไม่ขึ้น Git ไฟล์ CSS ที่ build แล้วอยู่ในโปรเจกต์ ไม่ใช้ Tailwind Play CDN ในหน้าจริง

## สถาปัตยกรรมระบบเชื่อมต่อ SQL Server

- **การเชื่อมต่อ**: `app/Database/db.php` ดึงค่าจาก `.env` เชื่อมต่อผ่าน `ODBC Driver 18 for SQL Server` / `pdo_odbc`
- **การจัดการภาษาไทย**: SQL Server เก็บข้อมูลด้วย Collation `Thai_CI_AS` ข้อมูล `nvarchar` ถูกแปลงผ่าน Hex / Binary เพื่อให้ตัวอักษรภาษาไทยแสดงผลและบันทึกลงฐานข้อมูลได้อย่างแม่นยำ ไม่สูญหายเป็นเครื่องหมายคำถาม (`?`)
- **ความปลอดภัย**: Transaction แบบ ACID ใน `public/api/order.php` ควบคุมการเปิดบิล บันทึกรายการ และอัปเดตยอดเงินให้อยู่ใน Transaction เดียวกันเสมอ พร้อม Rollback หากมีข้อผิดพลาด

PHP built-in server และ `config/router.php` ใช้พัฒนาเท่านั้น หากนำไปใช้กับ IIS/Apache/Nginx ต้องตั้ง document root/access rules เพื่อไม่เปิดเผย config, .env, logs และไฟล์ภายใน รวมถึงทดสอบระบบฐานข้อมูลก่อนเปิดรับออเดอร์จริง

## แหล่งไฟล์

- Alpine.js 3.14.9 — https://alpinejs.dev (MIT)
- SweetAlert2 11.22.2 — https://sweetalert2.github.io (MIT)
- Tailwind CSS 4.1.18 — https://tailwindcss.com (MIT)
- Noto Sans Thai — Google Fonts / SIL Open Font License
- ภาพอาหารตัวอย่างจาก Unsplash: `photo-1559314809-0d155014e29e`, `photo-1562565652-a0d8f0c59eb4`, `photo-1569718212165-3a8278d5f624`, `photo-1546069901-ba9599a7e63c`, `photo-1544145945-f90425340c7e`, `photo-1570197788417-0e82375c9371`

โปรดแทนที่ภาพ ชื่อ ราคา และข้อมูลส่วนผสมด้วยข้อมูลจริงของร้านก่อนใช้งาน
# ตะกร้าและการส่งเข้าครัว

เมื่อยืนยันสั่ง เว็บบันทึกรายการที่มี `Food_Que_STS = 'W'` และ `Print_STS = '1'` พร้อมปรับยอดและตัดสต็อกทันที เมื่อ POS เปลี่ยนเป็น `P` และอัปเดต `Fn_Doc_Date_Time` เว็บจะแสดงว่าส่งเข้าครัวแล้วพร้อมเวลายืนยันจากคอลัมน์ดังกล่าว ตรวจการทำงานร่วมกับการพิมพ์ของ POS บนฐานข้อมูลทดสอบก่อนใช้งานจริง

ตะกร้าแบบเดิมที่บันทึกไว้ในฐานข้อมูลจะย้ายกลับมา Session Storage เมื่อเปิดบิลจากอุปกรณ์เจ้าของตะกร้า โดยบันทึกสำเนาในแท็บก่อนลบเฉพาะแถวรอของอุปกรณ์นั้น ตาราง `Web_Cart_Lines` และ API เดิมยังคงไว้เพื่อรองรับการย้ายและอุปกรณ์ที่ยังไม่รีเฟรช ห้ามลบแถวรอของอุปกรณ์อื่นแบบเหมารวม

แอปไม่นับรายการสถานะว่างในยอดที่คำนวณและหน้ารายการที่สั่ง ทั้งนี้ควรตรวจสอบฝั่ง POS และรายงานอื่นที่อ่าน `Fnt_Detail` หรือ `V_Fnt_Detail` ว่าไม่นับรายการสถานะว่างก่อนยืนยันเช่นกัน

## สถานะบิลยกเลิกและสต็อก

เมื่อ POS เปลี่ยน `Fnt_Header.Doc_Sts` เป็น 3 เว็บจะแสดงว่าบิลถูกยกเลิกและไม่อนุญาตให้สั่งเพิ่ม เว็บไม่คืนสต็อกเมื่อยกเลิกบิล การตัดสต็อกตอนส่งออเดอร์บันทึกไว้ใน `Web_Stock_Deductions`

สำหรับฐานข้อมูลที่เคยติดตั้ง trigger คืนสต็อกของเว็บ ให้ตรวจและใช้ `database/migrations/003_disable_web_stock_return.sql` เพื่อปิด trigger เฉพาะตัวนั้น โดยไม่ลบรายการเก่า และไม่กระทบ trigger อื่นของ POS

ไฟล์ SQL ที่จำเป็นอยู่ใน `database/migrations/` ให้ตรวจสถานะตารางและสำรองฐานข้อมูลก่อนติดตั้ง โดยทดสอบบนฐานข้อมูลแยกก่อน ห้ามรันซ้ำเมื่อมีตารางหรือ trigger อยู่แล้ว

# ทดสอบด้วย Pest

ติดตั้ง dependencies สำหรับการพัฒนาโดยใช้ `composer install` แล้วรัน `composer test` ชุดทดสอบ API สร้างสำเนาไฟล์ชั่วคราวโดยไม่คัดลอก `.env` และปิดการเชื่อมต่อฐานข้อมูล จึงไม่เขียนข้อมูลลง POS จริง

ชุดนี้ตรวจสิทธิ์ วิธีเรียก API และกรณีข้อมูลจำเป็นขาดหรือฐานข้อมูลไม่พร้อม ยังไม่ครอบคลุมการเข้าสู่ระบบสำเร็จ การเปิดบิล การสั่งอาหาร หรือการตัดสต็อกจริง ซึ่งต้องใช้ฐานข้อมูล SQL Server สำหรับทดสอบที่แยกจากระบบร้าน

# ตรวจโค้ดและดู log

รัน `composer analyse` เพื่อตรวจโค้ด PHP ด้วย PHPStan (ระดับ 0) และ `composer test` เพื่อรัน Pest ระบบใช้ Monolog ส่งข้อผิดพลาดไปยัง PHP error log ซึ่งกำหนดตำแหน่งใน `php.ini` ของ IIS; ต้องติดตั้ง dependencies ด้วย `composer install --no-dev` บนเซิร์ฟเวอร์ หากยังไม่มี vendor ระบบจะใช้ PHP error log โดยตรง

### Audit log

ระบบบันทึกเหตุการณ์ลง SQLite ที่ `storage/audit/audit.sqlite` โดยสร้างโฟลเดอร์และตารางเมื่อมีเหตุการณ์แรก ต้องเปิด PHP extension `pdo_sqlite` และให้บัญชี PHP/IIS เขียนโฟลเดอร์ `storage` ได้ ไฟล์นี้ไม่อยู่ใน Git และกฎ IIS, Apache และ development router ปฏิเสธการเข้าถึง `storage` ผ่านเว็บ ผู้ดูแลต้องตรวจสิทธิ์และทดสอบกฎบนเครื่องจริงก่อนใช้งาน

บันทึกการเข้าสู่ระบบ/ออกจากระบบ การเปิดหรือเลือกบิลโต๊ะ การเปลี่ยนตะกร้า การส่งและยืนยันออเดอร์ การบันทึกค่าใช้จ่าย และการจัดการรูปสินค้า โดยระบุผลและข้อมูลอ้างอิงเท่าที่มี ตะกร้าเก็บข้อมูลก่อนและหลัง รวมหมายเหตุอาหาร เวลาจัดเก็บเป็น UTC โดยปกติ IP ใช้ `REMOTE_ADDR` หากใช้งานผ่าน reverse proxy ให้กำหนด `TRUSTED_PROXY_IPS` ใน `.env` เป็น IP ของ proxy ที่เชื่อถือได้ คั่นด้วยจุลภาค เช่น `TRUSTED_PROXY_IPS=::1,127.0.0.1` เฉพาะเมื่อ proxy เหล่านั้นควบคุม header `X-Forwarded-For` ได้อย่างปลอดภัย ระบบจะตรวจสอบสาย proxy จากขวาไปซ้ายและบันทึก IP แรกที่ไม่ใช่ proxy ที่เชื่อถือได้ หากไม่มี header หรือ header ไม่ถูกต้องจะใช้ `REMOTE_ADDR` แทน การตั้งค่านี้มีผลกับรายการใหม่เท่านั้น และไม่เปลี่ยนตัวจำกัดการเข้าสู่ระบบที่ยังใช้ `REMOTE_ADDR` ไม่เก็บรหัสผ่านหรือ session token เหตุการณ์ที่ถูกปฏิเสธตั้งแต่ชั้น middleware หรือ validation บางจุดและการทำรายการใน POS โดยตรงไม่ได้รวมอยู่ใน log นี้ รูปที่บันทึกใหม่ยังไม่ได้เก็บค่ารูปเดิม

SQLite และ SQL Server เป็นคนละฐานข้อมูล จึงไม่มี transaction ร่วมกัน หากกระบวนการหยุดหลัง SQL Server commit หรือ SQLite เขียนไม่ได้ audit อาจขาดรายการได้ โดยการเขียนที่ล้มเหลวจะรายงานใน PHP error log ไม่ย้อนผลรายการอาหาร ตรวจและแจ้งเตือน error log อย่างสม่ำเสมอ และจำกัดสิทธิ์อ่านไฟล์ audit ระบบลบรายการที่เก่ากว่า 30 วันไม่เกินวันละครั้ง เมื่อมีเหตุการณ์ใหม่ให้บันทึก หากไม่มีเหตุการณ์ใหม่ การลบจะรอจนมีเหตุการณ์ถัดไป สำรองข้อมูลด้วย SQLite backup API หรือหยุดการเขียนก่อนสำเนาไฟล์ และทดสอบกู้คืนเป็นระยะ สำเนาสำรองต้องกำหนดอายุเก็บแยกต่างหาก สำหรับหลายเว็บเซิร์ฟเวอร์ต้องใช้ที่เก็บส่วนกลางที่เหมาะสมแทนไฟล์แยกเครื่อง

# ตั้งค่าการเข้าสู่ระบบ

ติดตั้ง production dependencies ด้วย `composer install --no-dev` และให้ IIS สามารถเขียนโฟลเดอร์ `storage/rate-limit` ได้ ระบบจำกัดการลองเข้าสู่ระบบ 20 ครั้งต่อ IP ในช่วง 5 นาที และรีเซ็ตเมื่อล็อกอินสำเร็จ เครื่องที่แชร์ IP เดียวกันจะใช้โควตาร่วมกัน หากใช้หลายเครื่องเซิร์ฟเวอร์ ต้องตั้งค่าที่เก็บและ lock แบบใช้ร่วมกันก่อนเพื่อให้ข้อจำกัดมีผลครอบคลุมทุกเครื่อง

