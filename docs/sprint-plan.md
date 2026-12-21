# Pollido Eklentisi — Sprint Planı

> Tarih: 22 Aralık 2026 · Sürüm: 0.3.4 · Durum: Tüm sprintler tamamlandı — 0.3.4 yayına hazır
> Kapsam: `wpPluginPollido` eklentisi — `docs/sprint-plan.md`

Bu dosya, güvenlik denetimi ve entegrasyon testinden kalan işleri sprint sıralamasında toplamaktadır. Her sprintin sonunda doğrulama koşulu vardır; bir sonraki sprint eski sprintin kapatılmasına bağlıdır.

---

## Sprint 0 — Tamamlananlar (tarihçe)

| İş | Commit | Durum |
|----|--------|-------|
| Standart olay takibi modülü (`Coupon Applied`, `Login`, `Sign Up` her zaman; autoTrack kapalıyken `Product Viewed`, `Add To Cart`, `Remove From Cart`, `Search`, `Category Viewed`, `Begin Checkout`) | `81bec94` | ✅ |
| `add_to_cart` parametre sırası düzeltmesi (`product_id`, `quantity` sırası) | `3d9c7e4` | ✅ |
| `cart_item_removed` `WC_Cart::removed_cart_contents` kaynağına çevrildi | `3d9c7e4` | ✅ |
| Blok checkout `order-received` sayfasında `purchase` yedeği (kapalı da kullanılabilir, anahtar doğrulamalı) | `3d9c7e4` | ✅ |
| `identify`/`reset` — sunucu `userId` ile JS uzlaşması | `3d9c7e4` | ✅ |
| Klasik checkout'ta purchase tek sefer gönderilir (`$purchase_queued` erken dönüş) | `1336b2b` | ✅ |
| Olay kuyruğu `$_COOKIE` senkronizasyonu | `1336b2b` | ✅ |
| Çeviriler yeniden üretildi (181/181 korundu), sürüm 0.3.3 | `2148085` | ✅ |

**Doğrulamalar (0.3.3 itibariyle):** 19 PHPUnit test / 61 assertion ✅ · PHPCS 0 hata ✅ · `node --check` ✅ · `build/pollido.zip` 0.3.3 ile derlendi ✅

---

## Sprint 1 — Güvenlik sertleştirmesi: userId trust ✅ (0.3.4'te tamamlandı)

**Hedef:** Sunucuda kayıtlı kullanıcılarda, istemcinin (tarayıcı/script) gönderdiği `userId` yerine sunucunun hesaplağı `wp_<id>` tercih edilsin. İstemci `userId`'si yalnızca **anonim** ziyaretçilerde (ve açık manuel `Pollido.identify()` çağrısında) geçerli olsun.

### Tespit edilen zayıflık (Düşük-orta)

`/context`, `/page` ve `/event` rotaları, istemcinin gönderdiği `userId`'yi doğrulamaksızın kabul eder. `create_page_context()` yalnızca **boş** ise `get_pollido_user_id()`'ye düşer; dolu ise istemci değerini kullanır. Bir ziyaretçi, kendi Analytics içinde farklı bir kullanıcıya atama yapabilir (ör. admin'i taklit edilebilir).

### Yapılacaklar

1. `includes/class-pollido-plugin.php` — `create_page_context()` içinde logged-in kullanıcılarda istemci `userId`'sini yoksayma:
   ```php
   $user_id = $logged_in ? $this->get_pollido_user_id() : $this->sanitize_user_id( $user_id );
   ```
   Mevcut `if ( '' === $user_id && $logged_in )` bloğu yerine server preference.
2. `includes/class-pollido-rest.php` — `event()` metodunda aynı desen:
   `userId` boş ise `get_pollido_user_id()`; **dolu olup oturum açıksa** da `get_pollido_user_id()` tercih edilsin.
3. Sürüm 0.3.3 → 0.3.4: `pollido.php`, `package.json`, `README.md`, `readme.txt`, `readme.en_US.txt`, `tools/build-translations.php`, çeviriler yeniden üretildi.
4. Birim testi ekle (`create_page_context()` davranışı) — `tests/` altında, PHPUnit bootstrap uyumlu.
5. PHPCS + PHPUnit + `node --check` + paket derleme tekrarla.

### Doğrulama koşulu
- Logout edilmiş ziyaretçi `userId` gönderirse → anonim + istemci `userId`'si (manuel identify davranışı korunur).
- Giriş yapılmış kullanıcı aynı çağrıyı yaparsa → sunucu tercihi (`wp_<id>`), istemci değerine bakılmaz.
- Blok onay sayfasında `purchase` 1 kez; standart olaylar yine 1'er kez (reaksiyon regresyonu).

### Tamamlanma notu (22 Aralık 2026)
- `create_page_context()` ve REST `event()` sunucu tercihi uygulandı (`includes/class-pollido-plugin.php`, `includes/class-pollido-rest.php`).
- `tests/UserIdentityTest.php` eklendi: 4 test (anonim→istemci `userId`, giriş yapılmış→`wp_<id>`, boş `userId` regresi, anonim anonim kalır).
- Sürüm 0.3.4'e yükseltildi; çeviriler yeniden üretildi (181/181), POT/Po/Mo güncel.
- Doğrulama: 23 PHPUnit test / 73 assertion ✅ · PHPCS 0 hata ✅ · `php -l` ✅ · `node --check` ✅ · `build/pollido.zip` 0.3.4, 43 dosya ✅.

---

## Sprint 2 — Test ortamı temizliği ✅ (22 Aralık 2026'da tamamlandı)

**Hedef:** Test kalıntıları (kullanıcı, ürün, sipariş, kupon) ortamdan temizlensin; kod tabanında/pakette test verisi izleri kalmasın.

### Tespit edilen kalıntılar (MAMP localhost:8888, `testWP` DB)

| Varlık | Detay |
|--------|--------|
| Kullanıcılar | `muster` (ID 2, customer), `yeni_kullanici` (ID 3, customer) |
| Ürün | `Test Ürün` (ID 31) |
| Kupon | `INDIRIM10` (ID 32, %10) |
| Sipariş | `#33` (customer ID 2) |
| Mock API | `node mock-pollido-api.js` — :9001 (API) + :9002 (log) |

### Yapılacaklar

1. Mock API'yi durdur (`ps aux | grep mock-pollido-api`, SIGTERM).
2. `yeni_kullanici` ve `muster` kullanıcılarını sil (`WP user delete`).
3. Test siparişini ve kuponunu sil; test ürününü kaldır ya da "draft" durumuna al (`WP wc shop_order delete`, `wc shop_coupon delete`, `wc product delete`).
4. Testde kullanılmış `pollido_settings` değerini üretimi-benzeri duruma geri al (örn. `debug:0`).
5. `git status` — test şablon kalıntısı (`docs/`, `build/` hariç) temiz olduğunu doğrula.
6. Paket kontrolü: `unzip -l build/pollido.zip` üzerinde `muster`/`yeni_kullanici`/`localhost:8888`/`127.0.0.1:9001`/`pk_test_1234567890` arama — hepsi pakette **olmamalı**.

### Doğrulama koşulu
- `/Applications/MAMP/htdocs/wordpress` üzerinde test verisi kalmadı.
- Paket 0.3.x ile yeniden derleniyor ve temiz; zip içeriğine hiçbir test verisi girmemiş.

### Tamamlanma notu (22 Aralık 2026)
- Mock API süreci zaten kapalıydı; `mock-pollido-api.js` dosyası projede yok, :9001/:9002 dinleyen yok.
- Kullanıcılar `muster` (2) ve `yeni_kullanici` (3) silindi; yalnızca yönetici `ozan` (1) kaldı.
- Sipariş #33 (yorumları dahil), kupon #32 (`indirim10`) ve ürün #31 (`Test Ürün`) silindi; yetim postmeta/usermeta/term ilişkisi yok.
- `pollido_settings` üretim-benzeri duruma getirildi: `api_base_url=https://api.pollido.com`, `api_key=""`, `debug=0`.
- `wc-logs` içindeki test e-posta ve fatal-error logları silindi.
- `git status` temiz; `build/pollido.zip` (0.3.4, 43 dosya) `muster`/`yeni_kullanici`/`localhost:8888`/`127.0.0.1:9001`/`pk_test_1234567890` taramasından geçti — kalıntı yok.
- Not: MAMP MySQL işlemı betik boyunca açık tutuldu, sonda eski haline (kapalı) getirildi.

---

## Sprint 3 — Yayın hazırlığı ve nihai rapor ✅ (22 Aralık 2026'da tamamlandı)

**Hedef:** Temiz test ortamı + 0.3.4 sürümüyle paket derleyip final doğrulamayı tamamlamak.

### Yapılacaklar

1. Sprint 1 + 2 tamamlandıktan sonra: `php -l`, `phpcs` (0 hata), `phpunit` (≥19 test), `node --check`, `msgfmt` + `build-translations.php` tekrarla.
2. `tools/build-package.sh build/pollido.zip` ile paket derle (`unzip -l` ile 43 dosya doğrula).
3. `git add -A && git commit` — sürüm 0.3.4 ile "fix: ..." + "chore: sürüm 0.3.4'e yükselt".
4. `.gitignore` — `build/` zaten ignore'da; paketle dışarıya gitmemesini sağla.
5. Nihai rapor: değişen dosyalar, event listesi, server-preference userId durumu, test sonucu, `build/pollido.zip` ile yükleme yolu (WordPress Yönetici → Eklentiler → Yükleme diyaloğu).

### Tamamlanma notu (22 Aralık 2026)
- Doğrulama zinciri tekrarlandı: `php -l` ✅ · PHPCS 0 hata ✅ · PHPUnit 23 test / 73 assertion ✅ · `node --check` ✅ · çeviriler yeniden üretildi (181/181, fark yok) ✅.
- `build/pollido.zip` final koddan derlendi: 43 dosya, `Version: 0.3.4`; `build/` gitignore'da.
- Commit'ler mevcut: `27aade9` (fix) + `2b7447d` (chore: sürüm 0.3.4).
- Nihai rapor: `docs/final-report.md`.

---

## İntikal notları

- **Sprint 1 → 2:** Sprint 1'de eklenen değişiklikler geçerli; test verisi henüz silinmeden önce güvenlik çalışması tamamlanmalı (aksi takdirde manuel test çıkarılabilir).
- **Sprint 2 → 3:** Sprint 3 paketini **son** temiz ortam + final kodundan almalı; Sprint 1/2 öncesinde derlenen paketleri unutma.
- **Paket dağıtımı:** Paket `build/pollido.zip` (gitignore'da, commit edilmez). Kurulum yolu: WordPress Yönetici → Eklentiler → Yeni Eklenti → Yükleme.
