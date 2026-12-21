# Pollido 0.3.4 — Nihai Rapor (Sprint 3)

> Tarih: 22 Aralık 2026 · Sürüm: 0.3.4 · Durum: Yayına hazır
> Kapsam: `wpPluginPollido` eklentisi — Sprint 1 (güvenlik), Sprint 2 (test ortamı temizliği), Sprint 3 (yayın hazırlığı)

---

## 1. Özet

0.3.3'ten 0.3.4'e tek iş kapsamı yürütüldü: **giriş yapmış kullanıcılarda `userId` sunucu tercihi** güvenlik sertleştirmesi. Bunun yanında test ortamı temizlendi ve paket 0.3.4 ile yeniden derlendi. Kod tabanında başka işlevsel değişiklik yoktur.

## 2. Değişen Dosyalar (0.3.3 → 0.3.4)

| Dosya | Değişiklik |
|-------|------------|
| `includes/class-pollido-plugin.php` | `create_page_context()`: oturum açıkken istemci `userId`'si yok sayılır, sunucu kimliği (`wp_<id>`) tercih edilir + PHPCS stil temizliği |
| `includes/class-pollido-admin.php` | PHPCS stil temizliği (`phpcbf` hizalamaları + `render_test_form()` parametre yeniden adlandırma) |
| `includes/class-pollido-rest.php` | `event()` ucu: aynı sunucu tercihi deseni |
| `tests/UserIdentityTest.php` | **Yeni** — 4 birim testi (anonim/giriş yapmış × dolu/boş `userId`) |
| `pollido.php` | `Version: 0.3.4` + `POLLIDO_WP_VERSION` |
| `package.json` | `version: 0.3.4` |
| `README.md` | SVN yayın referansları 0.3.4 + İngilizce'ye çevrildi |
| `readme.txt` / `readme.en_US.txt` | `Stable tag: 0.3.4`, Upgrade Notice + Changelog girdileri; `readme.en_US.txt` Türkçe'ye çevrildi |
| `tools/build-translations.php` | `Project-Id-Version: Pollido 0.3.4` |
| `languages/pollido.pot`, `*.po`, `*.mo` | Yeniden üretildi (181/181 dizi, sürüm başlıkları güncel) |

Commit'ler: `27aade9` (fix) → `2b7447d` (chore: sürüm) → `716eddc` + `9baa02c` (docs) → `b3515a7` (rapor) → stil temizliği → readme dilleri (README.md EN, readme.en_US.txt TR).

## 3. userId Sunucu Tercihi (Güvenlik Düzeltmesi)

**Önceki durum (zayıflık, düşük-orta):** `/context`, `/page` ve `/event` rotaları istemcinin gönderdiği `userId`'yi doğrulamaksızın kabul ediyordu. Bir ziyaretçi kendi analitiğinde başka bir kullanıcıya (ör. yönetici) atfedebilirdi.

**Yeni durum:**

- **Giriş yapmış kullanıcı:** Kimlik daima sunucunun hesapladığı `wp_<id>` değeridir (`get_pollido_user_id()`); istemcinin gönderdiği `userId` yok sayılır. Kendi kimliği için `pollido_wp_user_id` filtresi veya `Pollido.identify()` kullanılabilir.
- **Anonim ziyaretçi:** İstemci `userId`'si geçerlidir — manuel `Pollido.identify()` akışı korunmuştur.
- Uygulanan noktalar: `Pollido_Plugin::create_page_context()` ve `Pollido_REST::event()`.

**Doğrulama:** `tests/UserIdentityTest.php` — 4 senaryonun tümü yeşil:

1. Anonim + istemci `userId` → istemci değeri korunur (`loginState: 0`).
2. Giriş yapmış + istemci `userId` → sunucu kimliği `wp_<id>` (`loginState: 1`), istemci değeri yok sayılır.
3. Giriş yapmış + boş `userId` → yine `wp_<id>` (regresyon koruması).
4. Anonim + boş `userId` → anonim kalır.

## 4. Olay Listesi

**Sunucu tarafı standart olaylar** (`Pollido_Standard_Events`):

- Her zaman: `Coupon Applied`, `Login`, `Sign Up`
- Yalnızca otomatik olay takibi (GA4/Meta Pixel) **kapalıyken**: `Product Viewed`, `Add To Cart`, `Remove From Cart`, `Search`, `Category Viewed`, `Begin Checkout`

**İstemci/SDK tarafı:** `page_view` (sayfa görüntüleme ayarı açıkken), `purchase` (klasik checkout, blok checkout `order-received` yedeği ve `woocommerce_thankyou` — üçünde tek sefer garantisi), `view_item`, `add_to_cart`, `remove_from_cart`, `begin_checkout`, `search`; `identify`/`reset` kimlik akışı sunucu `userId` ile uzlaşır.

Olay kuyruğu `$_COOKIE` ile senkronize olduğundan aynı istek içinde kuyruğa alınan olaylar düşmez (0.3.3 düzeltmesi, regresyon testi ile korunmuştur).

## 5. Test ve Kalite Sonuçları

| Kontrol | Sonuç |
|---------|-------|
| PHPUnit | ✅ 23 test / 73 assertion (19 mevcut + 4 yeni) |
| PHPCS | ✅ 0 hata / 0 uyarı (tamamen temiz) |
| `php -l` (tüm PHP dosyaları) | ✅ temiz |
| `node --check` (4 JS dosyası) | ✅ |
| Çeviri üretimi | ✅ 181/181 (en_US + tr_TR), `msgfmt` ile `.mo` derlendi, yeniden üretimde fark yok |
| Paket | ✅ `build/pollido.zip` — 43 dosya, `Version: 0.3.4` |

## 6. Test Ortamı Temizliği (Sprint 2 özeti)

- Test kullanıcıları (`muster`, `yeni_kullanici`), sipariş #33, kupon `INDIRIM10` ve ürün `Test Ürün` veritabanından silindi; yetim meta/kayıt kalmadı. Yalnızca yönetici hesabı duruyor.
- `pollido_settings` üretim-benzeri duruma getirildi: `api_base_url=https://api.pollido.com`, `api_key=""`, `debug=0`.
- Mock API süreci/dosyası yok; `wc-logs` test logları silindi.
- Paket taraması: `muster` / `yeni_kullanici` / `localhost:8888` / `127.0.0.1:9001` / `pk_test_1234567890` → **sıfır kalıntı**.

## 7. Paket ve Kurulum

Paket: `build/pollido.zip` (`.gitignore` kapsamındadır, depoya girmez; yalnızca runtime dosyalarını içerir — `docs/`, `tests/`, `tools/`, `vendor/` dahil değildir).

Kurulum yolu:

1. WordPress Yönetici → **Eklentiler → Yeni Eklenti Ekle → Eklenti Yükle**
2. "Zip Dosyası Seç" → `build/pollido.zip` → **Şimdi Kur**
3. Eklentiyi **Etkinleştir** → **Pollido > Ayarlar** ekranından API anahtarını girip bağlantı testini çalıştır.

Not: Test sitesinde (`/Applications/MAMP/htdocs/wordpress`) kurulu 0.3.1 kopyası varsa bu zip ile güncellenir.

## 8. Bilinen Bloklamayan Maddeler

- ~~PHPCS 52 stil uyarısı~~ **çözüldü:** 0.3.3'ten beri mevcut olan 50 hizalama uyarısı `phpcbf` ile, kalan 2 ReservedKeywordParametre uyarısı `render_test_form()` parametrelerinin (`$class`, `$return` → `$button_class`, `$return_page`) yeniden adlandırılmasıyla temizlendi. PHPCS artık hata **ve** uyarı içermez; değişiklikler salt biçimseldir (`git diff -w` boş).
- `wp-plugin-test/` dizini (depo dışında, boş `docker-compose.yml` iskeleti) Sprint 2 kapsamında değil; silinmedi.

---

**Sonuç:** 0.3.4, güvenlik sertleştirmesi, temiz test ortamı ve tam doğrulama zinciri ile yayına hazırdır.