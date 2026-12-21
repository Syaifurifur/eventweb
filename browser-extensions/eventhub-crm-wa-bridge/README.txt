EventHub CRM - WhatsApp Web 1-Tab Helper (v1.0.0)
=================================================

Fungsi:
Saat Anda klik nomor WhatsApp di halaman CRM (mode "WA Web (1 Tab)"),
ekstensi ini langsung mengarahkan ke tab WhatsApp Web yang sudah terbuka
di browser Anda tanpa membuka tab baru berulang kali.

Cara Pasang di Google Chrome / Microsoft Edge (cukup 1x per PC):
1. Ekstrak file eventhub-crm-wa-helper.zip ini ke folder yang tetap
   (misalnya: Documents\eventhub-crm-wa-helper).
2. Buka halaman ekstensi browser:
   - Chrome: chrome://extensions
   - Edge  : edge://extensions
3. Aktifkan sakelar "Developer mode" / "Mode pengembang".
4. Klik "Load unpacked" / "Muat yang dibongkar", lalu pilih folder
   "eventhub-crm-wa-helper" (folder yang berisi file manifest.json).
5. Refresh halaman CRM EventHub. Status "Ekstensi WA Web Aktif" akan muncul.

Cara Pasang di Mozilla Firefox:
- Uji Cepat (Sementara, hilang saat Firefox ditutup):
  1. Ekstrak file eventhub-crm-wa-helper-firefox.zip ke folder tetap.
  2. Buka: about:debugging#/runtime/this-firefox
  3. Klik "Load Temporary Add-on..." lalu pilih file manifest.json.
  4. Refresh halaman CRM EventHub.
- Permanen (Tetap aktif setelah Firefox ditutup):
  1. Unggah file eventhub-crm-wa-helper-firefox.zip (tanpa diekstrak) ke
     https://addons.mozilla.org/developers/ (gratis, pilih mode "On your own" / Unlisted).
  2. Unduh file .xpi hasil tanda tangan Mozilla lalu bagikan/buka di Firefox
     untuk pemasangan permanen 1 klik.

Catatan:
- Jika Anda sudah membuka tab WhatsApp Web, klik nomor di CRM akan langsung
  fokus ke tab tersebut dan membuka chat nomor tujuan.
- Jika belum ada tab WhatsApp Web yang terbuka, ekstensi membuka 1 tab saja
  dan memakainya ulang untuk semua klik nomor berikutnya.
