<p align="center">
  <img src=".github/readme/logo.webp" width="440" height="111" alt="Pinegrap: uzay penceresindeki astronot sincap ve Pinegrap yazısı">
</p>

# Pinegrap CMS

[English](README.md) | **Türkçe** | [Deutsch](README.de.md)

![PHP Sürümü](https://img.shields.io/badge/PHP-7.1%20--%208.6-777BB4?style=flat-square&logo=php)
![Veritabanı](https://img.shields.io/badge/MySQL%205.7%2B%20%7C%20MariaDB%2010.2%2B-4479A1?style=flat-square&logo=mysql&logoColor=white)
![Lisans](https://img.shields.io/badge/Lisans-MIT-green?style=flat-square)
![Durum](https://img.shields.io/badge/Durum-Aktif%20Geli%C5%9Ftirme-success?style=flat-square)

Pinegrap, PHP ile yazılmış, açık kaynaklı, hepsi bir arada bir web sitesi platformudur. Kendi tasarımıyla bir web sitesi, online mağaza, ön muhasebe (ERP), ekip çalışma alanı ve dış API tek kod tabanında yer alır; hazır bir tasarım şablonuyla yeni bir site dakikalar içinde yayına hazır olur. Yerleşik MCP sunucusu sayesinde Claude ve ChatGPT gibi yapay zekâ uygulamaları siteye kişinin kendi yetkileriyle bağlanıp çalışabilir.

Pinegrap, LiveSite'tan doğdu ve 2017'den beri Kodpen tarafından geliştirilmektedir. Paylaşımlı bir cPanel hesabından özel bir IIS sunucusuna kadar PHP'nin çalıştığı her yerde çalışır; Composer adımı, build pipeline ya da kurulacak bir dış hizmet gerekmez.

<p align="center">
  <img src=".github/readme/editor.webp" width="100%" alt="Online Mağaza şablonu açık görsel sayfa editörü: solda sayfa ağacı, tuvalde seçili ana bölüm, sağda seçenekleri">
</p>

---

## Bağlantılar

| | |
|---|---|
| **Web sitesi** | [pinegrap.com](https://pinegrap.com) |
| **Özellikler** | [pinegrap.com/features](https://pinegrap.com/features) |
| **Dokümantasyon** | [pinegrap.com/introduction](https://pinegrap.com/introduction) |
| **Değişiklikler** | [pinegrap.com/changelog](https://pinegrap.com/changelog) |
| **Canlı demo** | [demo.pinegrap.site](https://demo.pinegrap.site) |

---

## Demoyu deneyin

[demo.pinegrap.site](https://demo.pinegrap.site), kurmadan önce denemek isteyenler için hazırlanmış bir **demo kurulumudur**: siteyi gezin, yönetim panelini açın ve görsel editörle bir sayfa oluşturun. Lütfen orada gerçek kişisel bilgi ya da ödeme bilgisi girmeyin.

---

## Neler var?

Kısa bir özet; tam liste [pinegrap.com/features](https://pinegrap.com/features) sayfasında.

### Görsel sayfa editörü ve Tasarım tuvali

* **Görsel sayfa editörü:** Bootstrap 5 ya da özel CSS ile sürükle-bırak sayfalar, görünümler ve renk paletleri, ortak bileşenler, taslaklar ve sürüm geçmişi, tuvalin yanında kod editörü, ekranın ihtiyacı kadar AVIF ya da WebP olarak sunulan duyarlı görseller, etkileşimler ve bağlantıyla paylaşılan tıklanabilir prototipler.
* **Tasarım şablonları:** kurulum sırasında seçilebilen, her biri canlı önizlemeli 50'den fazla hazır tasarım (Online Mağaza, Restoran, Otel, Klinik, Hukuk Bürosu, Haber Portalı, Online Kurslar ve daha fazlası); HTML / ZIP içe aktarma ve WordPress, WooCommerce ve Shopify dışa aktarımları için içe aktarıcılar.
* **Tasarım tuvali:** Pinegrap'in kendi görsel editörü, bir görselin düzenlendiği her yerde: katmanlar ve gruplar, hazır tasarımlar, metin stilleri ve fotoğraf çerçeveleri, GIF olarak kaydedilen animasyon ve siteyle birlikte çevrilen görseller.
* **Dosyalar:** Word ve Excel önizlemeli dosya yöneticisi, her ekranda dosya, görsel ve sayfa için tek seçici, Google Drive, OneDrive ve Dropbox'tan dosya seçme.

### E-ticaret ve ERP

* **Mağaza:** varyantlı ve paket ürünlü katalog, kampanyalar, kuponlar, hediye kartları ve mağaza kredisi, abonelikler, favori listeleri, doğrulanmış alıcı yorumları ve müşteri iadeleri; alıcının para birimiyle pazarlar, alıcının ülkesine göre AB KDV'si ve tek durak (OSS) raporu.
* **Ödeme ve kargo:** Stripe (kart, Apple Pay, Google Pay, iDEAL, Klarna ve diğerleri), PayPal, iyzico ve PayTR; kargo etiketleri ve canlı kargo ücretleri, lokasyon bazında stok ve satış noktası ekranı.
* **Satış kanalları:** Google Merchant Center ve yapay zekâ alışveriş asistanları için ürün beslemeleri; eBay, Etsy, Trendyol ve n11'de satış.
* **ERP:** müşteri ve tedarikçi carileri, faturalar, teklifler, irsaliyeler, satın alma siparişleri, stok, kasa ve banka, raporlar, web siparişleri için otomatik fatura, Xero senkronizasyonu; Logo İşbaşı ya da Paraşüt üzerinden e-Fatura / e-Arşiv.

### Çalışma Alanı

* **Ekip çalışması:** kanallar, görevler, planlama panosu, takvim, notlar, misafir odaları, onaylar, zaman takibi ve programlanmış işlemler.
* **Görüşme ve e-posta:** ekran paylaşımlı sesli ve görüntülü aramalar, bir kanala düşen gelen e-postalar.
* **Otomasyon:** iş akışı tabloları, tuval üzerinde kutu ve oklarla çizilen akışlar, kanalların içinde canlı sayfalar ve tuvaller.
* **Ajanlar:** Pinegrap AI, Claude ya da kendi ajanlarınız kanallarda ve görevlerde, her biri izin verilen değişiklikler içinde yardım eder.

### Bağlantılar ve yapay zekâ entegrasyonları

* **MCP sunucusu ve OAuth 2.1:** Claude ve ChatGPT gibi yapay zekâ uygulamaları siteye kişinin kendi yetkileriyle bağlanır ve yüzlerce araçla çalışır.
* **Dış API:** izinli anahtarlar, OpenAPI tanımı, webhook'lar ve otomasyon platformu bağlantıları.
* **Bağlı servisler:** e-posta ve yedekler için Google ve Microsoft hesapları, Google Analytics ve Search Console, uyarılar için Slack, Microsoft Teams ve Telegram, S3 uyumlu depolama, MailChimp ve Cloudflare; Notion, Linear ve GitHub gibi uzak MCP sunucuları Çalışma Alanı'na tek tıkla eklenir.
* **Üründe yapay zekâ:** ürün ve sayfa metinleri için Yapay zekâ ile yaz, tek bir tariften taslak site, llms.txt ve yapay zekâ tarayıcı kuralları, Ziyaretçiler'de yapay zekâ görünürlüğü.

### Ayrıca

* **İçerik:** sayfalar, blog, foto galeriler, menüler, yorumlar, koşullu alanlı, adımlı ve ödeme adımlı formlar, rezervasyonlu takvimler, randevu alma, site içi arama ve Geri Dönüşüm Kutusu.
* **Çok dilli siteler:** sayfalar, mağaza, formlar ve e-postalar `/en/` gibi bir önek altında başka dillerde sunulur; birden çok çeviri motoruyla Çeviriler ekranı ve otomatik dil yönlendirme.
* **Giriş ve güvenlik:** Google, Microsoft ya da Apple ile giriş, iki adımlı giriş ve geçiş anahtarları (passkey), roller, imzalı yazılım güncellemeleri, KVKK ve GDPR talepleri için kişisel veri dışa aktarma ve silme; bot denetimi, hız sınırları, ülke kısıtlaması ve güvenlik başlıklarıyla yerleşik web uygulama güvenlik duvarı.
* **Operasyon:** gerçek kullanıcı sayfa hızıyla Ziyaretçiler özeti, SEO puanı ve gecelik erişilebilirlik raporu (WCAG 2.2); yerleşik sayfa önbelleği; tek tıkla onarımlarıyla Sistem Durumu; uzak kopyalı zamanlanmış yedekler ve her güncellemeden önce yedek; bakım modu; yönetim panelinden güncelleme.
* **Yönetim paneli:** İngilizce, Türkçe ve Almanca, uygulama olarak kurulabilir; herkesin kendine göre düzenlediği bir pano ve her ekranda o ekranın pinegrap.com'daki dokümantasyonunu açan "?" düğmesi.

### Gururla monolitik

* **Composer yok, build pipeline yok, `node_modules` yok.** Dosyaları yükle, kurulumu çalıştır, bitti.
* **Tek kod tabanı, tek dağıtım.** Her şey birlikte gelir ve sürümlü yükseltme adımlarıyla birlikte güncellenir.
* **PHP'nin çalıştığı her yerde çalışır.** Kökleri 2001'e uzanan, gerektiğinde hâlâ düz FTP ile dağıtılabilen bir üretim kod tabanı.

---

## Ekran görüntüleri

<table>
  <tr>
    <td width="50%" valign="top">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset=".github/readme/dashboard-dark.webp">
        <img src=".github/readme/dashboard-light.webp" alt="Pano: günün siparişleri ve ziyaretleri, hedefler, Sistem Durumu ve Claude'u bağlama kartı">
      </picture>
      <p align="center"><sub>Pano: günün rakamları, hedefler ve Sistem Durumu</sub></p>
    </td>
    <td width="50%" valign="top">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset=".github/readme/workspace-dark.webp">
        <img src=".github/readme/workspace-light.webp" alt="Çalışma Alanı: yapılacaklar listesi ve bahsetmelerle bir ekip kanalı; kararlar, görevler ve dosyalar sekmeleri">
      </picture>
      <p align="center"><sub>Çalışma Alanı: görevleri, kararları ve dosyalarıyla ekip kanalları</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/store.webp" alt="Online Mağaza şablonuyla kurulmuş bir mağazanın ana sayfası: arama, kategori menüsü, kampanya blokları ve kategoriler">
      <p align="center"><sub>Online Mağaza şablonuyla kurulmuş bir mağaza</sub></p>
    </td>
    <td width="50%" valign="top">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset=".github/readme/orders-dark.webp">
        <img src=".github/readme/orders-light.webp" alt="Siparişler ekranı: satış toplamları, en çok satan ürünler grafiği, ödeme yöntemleri ve sipariş listesi">
      </picture>
      <p align="center"><sub>Satış grafikleri ve süzgeçleriyle siparişler</sub></p>
    </td>
  </tr>
</table>

<p align="center">
  <img src=".github/readme/phone-store.webp" width="24%" alt="Mağazanın ana sayfası telefonda">
  <img src=".github/readme/phone-products.webp" width="24%" alt="Mağazanın fiyatlı ve Sepete Ekle düğmeli ürünleri telefonda">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/readme/phone-dashboard-dark.webp">
    <img src=".github/readme/phone-dashboard-light.webp" width="24%" alt="Pano telefonda">
  </picture>
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/readme/phone-workspace-dark.webp">
    <img src=".github/readme/phone-workspace-light.webp" width="24%" alt="Bir Çalışma Alanı kanalı telefonda">
  </picture>
</p>
<p align="center"><sub>Telefonda: mağaza, ürünleri, pano ve Çalışma Alanı</sub></p>

<table>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/dashboard-visitor-map.webp" alt="Pano: günün rakamları, ziyaret haritası, hedefler ve son siparişler">
      <p align="center"><sub>Pano ve ziyaret haritası</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/agent-chat.webp" alt="Bir Çalışma Alanı kanalında ekibin sorusunu yanıtlayan Claude">
      <p align="center"><sub>Kanalda Claude</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/erp-dashboard.webp" alt="ERP özeti: alacaklar, borçlar, aylık satış ve kâr, kasa ve banka, yaşlandırma">
      <p align="center"><sub>ERP: kasa, banka ve alacaklar</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/erp-invoices.webp" alt="Faturalar listesi: numara, tarih, vade, cari, durum ve kalan tutar">
      <p align="center"><sub>ERP faturaları</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/workspace-calendar.webp" alt="Çalışma Alanı takvimi: ayın görevleri, plan kalemleri ve kişi başına iş yükü">
      <p align="center"><sub>Çalışma Alanı takvimi</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/workspace-board.webp" alt="Planlama panosu: ekipteki her kişinin haftalık işleri ve doluluk oranı">
      <p align="center"><sub>Planlama panosu</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/automation-flow.webp" alt="Bir otomasyon akışı: zaman tetikleyicisi, stok koşulu ve bildirim kutuları">
      <p align="center"><sub>Otomasyon akışları</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/connections.webp" alt="Bağlantılar ekranı: siteyle çalışan dış servisler ve durumları">
      <p align="center"><sub>Bağlantılar</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/page-designer.webp" alt="Görsel sayfa editörü: tuvalde seçilen başlığın metni yerinde yeniden yazılıyor">
      <p align="center"><sub>Görsel sayfa editörü</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/artifact-canvas.webp" alt="Yapıt Tuvali: bir fotoğrafın üstünde metin katmanları ve yazı tipi önerileri">
      <p align="center"><sub>Yapıt Tuvali</sub></p>
    </td>
  </tr>
</table>

---

## Sistem gereksinimleri

| | |
|---|---|
| **PHP** | 7.1'den 8.6'ya kadar. Her değişiklik PHP 7.1 ve 8.6'da test edilir. Canlı bir site için güvenlik güncellemesi almaya devam eden bir PHP sürümü kullanın. |
| **Veritabanı** | MySQL 5.7 veya üstü ya da MariaDB 10.2 veya üstü (kurulum MySQL 5.6 ve MariaDB 10.1'i kabul etmez) |
| **Web sunucusu** | `mod_rewrite` ile Apache ya da LiteSpeed, URL Rewrite ile Microsoft IIS ya da nginx |
| **PHP eklentileri** | `mysqli`, `mbstring`, `openssl`, `curl`; görseller için GD ya da Imagick; güncelleme, yedek ve içe aktarma için `zip` |
| **Yazma izni** | Yapılandırma, yedekler ve geçici dosyalar için `pinegrap/data/`; yönetim panelinden güncelleme için `pinegrap/` klasörünün tamamı |

---

## Kurulum

### 1. Dosyaları edinin

**İndirme Asistanı (en hızlısı):** [`download_assistant.php`](download_assistant.php) dosyasını web kök dizininize yükleyin, `https://alan-adiniz.com/download_assistant.php` adresini açın ve **Install** düğmesine tıklayın. Asistan son kararlı paketi indirir, `pinegrap/` klasörüne açar ve kurulum sihirbazını başlatır.

**GitHub'dan:** son sürümü [GitHub Releases](https://github.com/kodpen/PinegrapCMS/releases) sayfasından indirin ya da depoyu klonlayın ve dosyaları document root'a (veya bir alt klasöre) yükleyin. `main` dalı yayınlanmış sürümleri taşır; süren çalışmalar `development` dalına gelir.

```bash
git clone https://github.com/kodpen/PinegrapCMS.git
```

### 2. Kurulum sihirbazını çalıştırın

1. Boş bir MySQL / MariaDB veritabanı ve üzerinde tam yetkili bir kullanıcı oluşturun.
2. `https://alan-adiniz.com/pinegrap/install/` adresini açın ve altı adımı izleyin: kaynak (başlangıç sitesi ya da sunucudaki bir yedekten veya zip dosyasından geri yükleme), yönetim paneli dili, site tasarımı (başlangıç sitesi ya da bir tasarım şablonu), veritabanı, ilk yönetici hesabı ve kurulum.
3. Kurulum tabloları oluşturur, üretilen şifreleme anahtarıyla `pinegrap/data/config.php` dosyasını yazar ve web sunucusu kurallarını yazar: Apache'de `.htaccess`, IIS'te `web.config`; nginx'te ise sunucu bloğunuza kopyalamanız için `nginx.conf.sample`.

### 3. Genel görevi zamanlayın (önerilir)

```cron
* * * * * php /path/to/pinegrap/job.php
```

Tek bir zamanlanmış görev yeterlidir. **Ayarlar › Genel › Cron işleri** bölümünde **Cron İşlerini Otomatik Yürüt** seçeneğini açın ve genel görevin sizin yerinize, her turda bir tane olmak üzere çalıştıracağı işleri seçin: e-posta kampanyaları, webhook gönderimi, arama dizini, SEO denetimleri, yedekler ve diğerleri. Her işi ayrı zamanlamak isterseniz aynı kart her birinin tam komutunu listeler (Windows'ta Görev Zamanlayıcı'yı kullanın).

---

## Docker ile deneyin

[`docker/`](docker/) klasöründe bir Docker Compose yığını var: nginx, PHP-FPM, genel görev ve MariaDB 10.11, her biri kendi konteynerinde. Pinegrap'i kendi bilgisayarınızda denemenin en hızlı yolu budur; yönettiğiniz bir sunucuda siteyi bununla da çalıştırabilirsiniz. Asıl kurulum yolu yukarıdaki kurulumdur.

```bash
git clone https://github.com/kodpen/PinegrapCMS.git
cd PinegrapCMS
docker compose -f docker/docker-compose.yml up -d
```

`http://localhost:8080/pinegrap/install/` adresini açın ve kurulum sihirbazını çalıştırın. Veritabanı adımında **Veritabanı Sunucusu** alanına `db` yazın; veritabanı adı, kullanıcı adı ve parola `pinegrap` (ya da `PG_DB_NAME`, `PG_DB_USER` ve `PG_DB_PASSWORD` ile verdikleriniz).

**Sihirbazsız:** ilk yöneticiyi ilk başlatmadan önce verin, başlangıç sitesi sizin yerinize kurulsun:

```bash
PG_INSTALL_ADMIN_EMAIL=siz@example.com PG_INSTALL_ADMIN_PASSWORD='uzun bir parola seçin' \
PG_INSTALL_STARTER=turkish_default \
  docker compose -f docker/docker-compose.yml up -d
docker compose -f docker/docker-compose.yml logs install
```

Site bundan sonra `http://localhost:8080/` adresinde, yönetim paneli `http://localhost:8080/pinegrap/` adresindedir.

* **İmajlar:** `--build` olmadan Compose her sürüm için yayınlanan imajları kullanır: `ghcr.io/kodpen/pinegrap-app` ve `ghcr.io/kodpen/pinegrap-web`. Makinede yoksa onları çeker; yalnız çekilemezlerse kopyanızdaki dosyalardan derler. `docker compose -f docker/docker-compose.yml pull` imajları önceden indirir ve makinedeki eskilerinin yerine koyar. `PG_IMAGE_TAG` etiketi seçer: `latest` (varsayılan) en yeni sürümü izler, `v2026.11.0` gibi bir sürüm etiketi o sürümde kalır. `up -d --build` ise iki imajı aynı adlarla kopyanızdaki dosyalardan derler: kendi değiştirdiğiniz bir kopya için bunu kullanın. Böyle derlenen imajlar, bir sonraki `pull` onları değiştirene kadar kullanılır.
* **Ayarlar** kabuktan ya da `docker/.env` dosyasından okunur: `PG_HTTP_PORT` (8080), `PG_DB_PASSWORD` (`pinegrap`; deneme dışında ilk başlatmadan önce kendi parolanızı verin), `PG_INSTALL_STARTER` (`english_default` ya da `turkish_default`) ve [`docker/docker-compose.yml`](docker/docker-compose.yml) dosyasının başında listelenen diğerleri.
* **Verileriniz** iki Docker biriminde (volume) kalır: `pinegrap_data` (yapılandırma, yüklenen dosyalar, yedekler) ve `pinegrap_db`. `docker compose -f docker/docker-compose.yml down` siteyi durdurur ve birimleri korur; `down -v` siteyi siler.
* **Güncelleme:** yazılım imajdan gelir. Compose dosyası da yeni sürümünki olsun diye kopyanızı güncelleyin (`git pull` ya da yeni sürüm dosyaları), sonra `docker compose -f docker/docker-compose.yml pull` ve `up -d` komutlarını çalıştırın: konteynerler yeni imajlarla yeniden oluşturulur. `PG_IMAGE_TAG` bir sürüm etiketiyse önce yeni etiketi verin; imajları kendiniz derliyorsanız bunun yerine `up -d --build` çalıştırın. Veritabanı adımları, yönetim panelinin bir sonraki girişte açtığı yükseltme ekranından ya da hemen `docker compose -f docker/docker-compose.yml exec -u www-data app php pinegrap/install/index.php automated_upgrade` ile çalışır. Yönetim panelinden kurulan bir güncelleme yalnız konteynerler yeniden oluşturulana kadar kalır.

---

## Güncelleme

Güncellemeler yönetim panelinden (**Yazılım Güncelleme**), Kararlı ya da Beta kanalından kurulur. Veritabanı değişiklikleri kendiliğinden çalışan sürümlü yükseltme adımları olarak gelir; elle SQL gerekmez. Bir güncelleme eksik dosya bırakırsa **Yazılımı Onar** sürüm dosyalarını geri yükler ve veritabanı adımlarını yeniden çalıştırabilir.

Her sürümde nelerin değiştiği: [pinegrap.com/changelog](https://pinegrap.com/changelog).

---

## Tarihçe

Pinegrap, hayatına 2001'den itibaren Camelback Web Architects tarafından geliştirilen **LiveSite** olarak başladı. 2017'den beri **Erdal Güral (Kodpen)** tarafından Pinegrap adıyla sürdürülüp geliştirilmektedir; son LiveSite güncellemesi (2019) tamamen entegre edilmiştir. LiveSite, ayrı bir legacy sürüm olarak erişilebilir durumdadır.

---

## Katkı ve güvenlik

Hata bildirimleri, çeviriler, tasarım şablonları ve küçük düzeltmeler memnuniyetle karşılanır. Çekirdeği (güvenlik duvarı, giriş, ödeme, muhasebe ve görsel sayfa editörü) bakımcılar değiştirir; küçük bir düzeltmeden büyük her değişiklik önce bir issue olarak açılır, böylece kod yazılmadan yaklaşımda anlaşırız. Neleri kabul ettiğimiz, kurulum, iş bitirme ölçütleri ve issue kuralları için [CONTRIBUTING.md](CONTRIBUTING.md) dosyasına bakın. Pull request'ler `development` dalına açılır. Güvenlik bulguları [SECURITY.md](SECURITY.md) içinde anlatıldığı gibi gizli kanaldan bildirilir; lütfen bunlar için herkese açık issue açmayın.

---

## Lisans

[MIT Lisansı](license.txt) ile yayınlanmıştır.

Telif Hakkı © 2001–2019 Camelback Consulting, Inc. · © 2017–2026 Kodpen
