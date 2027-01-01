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
  <img src=".github/readme/hero.webp" width="100%" alt="Sayfa Tasarım Stüdyosu'nda açık bir kafe sitesi, yanında aynı sitenin telefondaki hâli">
</p>

<p align="center">
  <a href="https://youtu.be/iNKmNeI_vMo">Pinegrap'i 85 saniyede izleyin</a> ·
  <a href="https://youtu.be/FMUcJ0iMRPk">Pinegrap'in mimarisi (15 dakika)</a> ·
  <a href="https://youtu.be/xpqrF2ETD6k">Pinegrap AI iş başında</a>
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
| **Videolar** | [pinegrap.com/media](https://pinegrap.com/media) |

---

## Demoyu deneyin

[demo.pinegrap.site](https://demo.pinegrap.site), kurmadan önce denemek isteyenler için hazırlanmış bir **demo kurulumudur**: siteyi gezin, yönetim panelini açın ve görsel editörle bir sayfa oluşturun. Lütfen orada gerçek kişisel bilgi ya da ödeme bilgisi girmeyin.

---

## Tasarım şablonları

Yeni bir site boş sayfayla değil, bitmiş bir tasarımla başlar. Pinegrap 50'den fazla şablonla gelir: kafe, tiyatro ve seyahat acentesinden online mağazaya, haber portalına ve kliniğe kadar. Her şablon sayfaları, menüleri ve örnek içeriğiyle kurulur, canlı önizlemesi vardır ve Sayfa Tasarım Stüdyosu'nda baştan sona düzenlenebilir.

<p align="center">
  <picture>
    <source media="(prefers-reduced-motion: reduce)" srcset=".github/readme/templates-tour-still.webp">
    <img src=".github/readme/templates-tour.webp" width="100%" alt="Şablonlarla kurulmuş altı site art arda: kafe, konferans, galeri, pazar yeri, tiyatro ve seyahat acentesi">
  </picture>
</p>

<p align="center">
  <img src=".github/readme/templates-wall.webp" width="100%" alt="On altı farklı tasarım şablonuyla kurulmuş ana sayfalardan oluşan bir duvar">
</p>
<p align="center"><sub>Bunların hepsi gerçek Pinegrap sayfaları; şablonlar kurulduğu hâliyle görüntülendi.</sub></p>

---

## Pinegrap AI, Claude ve kendi asistanınız

Sitenin tamamını bilen asistanlar: mağaza, sayfalar, muhasebe, Çalışma Alanı. Kendi cümlelerinizle sorun; sizin yetkilerinizle sitenin kayıtlarından cevap verirler; önerdikleri değişiklikler **siz Uygula'ya basana kadar** kart olarak bekler.

<p align="center">
  <img src=".github/readme/assistant.webp" width="100%" alt="Bir Çalışma Alanı kanalında Claude: stoğu tükenen ürünleri sıralıyor, bir görev ve iki ürün değişikliği öneriyor, her birinin Uygula düğmesi var; yanında Pinegrap AI seçili Asistan sütunu">
</p>
<p align="center"><sub>Claude sipariş ekibine cevap veriyor ve değişiklikleri öneriyor; yanında Asistan sütunu açık.</sub></p>

<table>
  <tr>
    <td width="25%" align="center" valign="top"><h3>400+</h3>Claude ve diğer yapay zekâ uygulamaları için araç</td>
    <td width="25%" align="center" valign="top"><h3>120+</h3>önerebildikleri değişiklik türü</td>
    <td width="25%" align="center" valign="top"><h3>700+</h3>sitenin API'sinde uç nokta</td>
    <td width="25%" align="center" valign="top"><h3>10</h3>Claude için hazır beceri</td>
  </tr>
</table>

<table>
  <tr>
    <td width="50%" valign="top">
      <h3>Pinegrap AI</h3>
      <p>Panelin kendi asistanı, her ekranda. Pinegrap Premium'un parçası.</p>
      <ul>
        <li><b>Siteyi sizin için okur:</b> satışlar, stok, siparişler, ziyaretçiler, e-postalar ve raporlar</li>
        <li><b>Değişikliği hazırlar:</b> fiyatlar, ürünler, kampanyalar, menüler, formlar ve sayfalar; tek seferde çok sayıda kayıt</li>
        <li><b>Tasarlar:</b> Sayfa Tasarım Stüdyosu'nda sayfalar, canlı sayfalar, afişler, sunumlar, görseller ve videolar</li>
        <li><b>Yazar:</b> blog yazıları, belgeler, ürün metinleri ve yanıtlar</li>
        <li><b>Rutini yürütür:</b> görevler, hatırlatmalar ve tek cümleden çizilen akışlar</li>
      </ul>
      <p><a href="https://youtu.be/xpqrF2ETD6k"><strong>Pinegrap AI'ı iş başında izleyin</strong></a></p>
    </td>
    <td width="50%" valign="top">
      <h3>Claude</h3>
      <p>Kendi Claude'unuz, yerleşik MCP sunucusu üzerinden bağlı.</p>
      <ul>
        <li><b>Sitenin her yerinde çalışır:</b> mağaza, ERP, içerik, formlar, takvimler ve Çalışma Alanı</li>
        <li><b>Ekibe katılır:</b> kanallarınızda cevap veren, görev alan ve değişiklik öneren bir üye</li>
        <li><b>Üretir:</b> tablolarınıza bağlı canlı sayfalar ve tuvaller</li>
        <li><b>İşi bilir:</b> siparişler, ürünler, sayfalar, blog yazıları, formlar, e-posta ve gününüz için beceriler</li>
        <li><b>Kullandığınız her yerde:</b> Claude uygulaması ve Claude Code; ChatGPT ve diğer MCP uygulamaları da bağlanır</li>
      </ul>
      <p><a href="https://pinegrap.com/claude"><strong>Claude'u bağlayın</strong></a> · <a href="https://github.com/kodpen/pinegrap-claude-plugin">Claude eklentisi</a></p>
    </td>
  </tr>
</table>

### Kendi asistanınızı getirin

ChatGPT, Gemini ya da başka bir model mi kullanıyorsunuz? Kendi anahtarınızla her Pinegrap sitesine bağlayın. Bir kez kısa bir yetenek ve güvenlik testinden geçer, sonra panelde Pinegrap AI ile aynı araçlarla, aynı Uygula düğmesiyle çalışır.

<p align="center">
  <b>ChatGPT</b> · <b>Gemini</b> · <b>Claude</b> · <b>Perplexity</b> · <b>Grok</b> · <b>Mistral</b> · <b>DeepSeek</b> · <b>Qwen</b><br>
  <sub>ayrıca OpenRouter, Azure OpenAI ya da kendi sunucunuzdaki bir model</sub>
</p>

<table>
  <tr>
    <td width="33%" valign="top"><b>Sizinle konuşur</b><br>Asistan sütununda, kanallarda, notlarda ve görevlerde. Siteyi sizin yetkilerinizle okur, fazlasıyla değil.</td>
    <td width="33%" valign="top"><b>Değişiklik hazırlar</b><br>Ürünler, fiyatlar, siparişler, faturalar, içerik ve formlar; aynı anda birçok kayıt, onayladığınız kartlar olarak.</td>
    <td width="33%" valign="top"><b>Tasarlar</b><br>Sayfa Tasarım Stüdyosu'nda sayfalar, Yapıt Tuvali'nde afişler ve slaytlar; adım adım, her adım geri alınabilir.</td>
  </tr>
  <tr>
    <td width="33%" valign="top"><b>Görür</b><br>Modeli görsel okuyabiliyorsa eklediğiniz görsellere ve üzerinde çalıştığı tasarıma bakar.</td>
    <td width="33%" valign="top"><b>Akışlarda çalışır</b><br>Bir otomasyonun kutusunu doldurur, bir onaya görüş verir, günlük özetinizi yazar.</td>
    <td width="33%" valign="top"><b>Ya da dışarıdan bağlanır</b><br>MCP destekleyen asistan uygulamaları siteye giriş yapar, kendi pencerelerinden çalışır.</td>
  </tr>
</table>

<p align="center"><sub>Pinegrap AI, 3D çizimler ve Site bekçisi Pinegrap Premium ile gelir; bekçi sizin asistanınızla da çalışabilir.</sub></p>

### Site bekçisi

Sitenize bir bekçi verin. Neye göz kulak olacağını kendi cümlelerinizle anlatın ya da hazır görevlerden seçin; bir kez izin verin, gece gündüz kendi kendine uyansın, işi yapsın ve size yazsın.

<p align="center">
  <img src=".github/readme/site-keeper.webp" width="100%" alt="Ortada Pinegrap'in astronot sincabı, çevresinde Site bekçisinin sekiz görevi: siteyi izle, güvenliği izle, günlük özet, blog yazısı yaz, siparişleri takip et, kataloğu doğru tut, yorumları yanıtla, siteyi düzenli tut">
</p>

#### Kendi alarmını kurar

Belirli saatlerde çalışmak işin yarısı. Bir şeye yeniden bakmak gerektiğinde bekçi zamanı kendisi seçer, kendine not bırakır ve o an uyanır; kimsenin oturum açmış olması gerekmez: ödenmeyen siparişe yarın saat onda, onardığı sayfaya bir saat sonra, kampanyaya başladığı sabah. Beş dakika sonrasından üç ay sonrasına kadar; bekleyen her uyanmayı görür, isterseniz kaldırırsınız.

<p align="center">
  <img src=".github/readme/site-keeper-wakes.webp" width="100%" alt="Dört kartta tek bir konu: pazartesi yeni bir sipariş bekçiyi uyandırıyor, ödemesi henüz yok; bekçi salı 10:00 için kendi alarmını kuruyor; uyanıp siparişin hâlâ ödenmediğini görüyor; site sahibine yazıyor ve cuma günü yeniden bakacak">
</p>

<table>
  <tr>
    <td width="33%" valign="top"><b>Göz kulak olur</b><br>Uyarılar, hata veren sayfalar, sessizleşen formlar, dolan disk, alınamayan yedek, ödenmeyen ve geciken siparişler, azalan stok: müşteriden önce sizin haberiniz olur.</td>
    <td width="33%" valign="top"><b>İş yapar</b><br>Haftada bir, sitenin her dilinde blog yazısı; onarılan kırık bağlantılar ve eksik metinler; sizin üslubunuzla yanıtlanan yorumlar.</td>
    <td width="33%" valign="top"><b>Size hesap verir</b><br>Her çalışması kayıtlıdır ve geri alınabilir. Sessiz saatler, harcama sınırı ve deneme haftası sizin elinizde; fiyat, stok, rol ve anahtarlara dokunmaz.</td>
  </tr>
</table>

### Asistanlar daha neler yapar?

<table>
  <tr>
    <td width="33%" valign="top"><b>Hatırlar</b><br>Söyledikleriniz kanalda, kişide ya da sitede kalır; düzeltebilir ya da unutturabilirsiniz.</td>
    <td width="33%" valign="top"><b>İşi bitirir</b><br>Bir siparişin faturası, irsaliyesi ve kargo etiketi tek kartta gelir; tek onayla sırayla yapılır.</td>
    <td width="33%" valign="top"><b>Kendi işini denetler</b><br>Yaptığı sayfaya ya da görsele bakar, siz görmeden kusurunu düzeltir.</td>
  </tr>
  <tr>
    <td width="33%" valign="top"><b>Web'de arar</b><br>Pinegrap AI, sitenin bildiklerinin yanına webden kaynağıyla birlikte cevap ekler.</td>
    <td width="33%" valign="top"><b>Kaldığınız yerden sürdürür</b><br>Eski konuşmalar listelenir, aranır, sabitlenir ve devam eder.</td>
    <td width="33%" valign="top"><b>Ekranınızı izler</b><br>İzin verdiğinizde sizin gördüğünüzü görür, karşınızdaki işte yardım eder.</td>
  </tr>
</table>

---

## Neler var?

Ana parçaların kısa bir özeti; tam liste [pinegrap.com/features](https://pinegrap.com/features) sayfasında.

### Sayfa Tasarım Stüdyosu ve Yapıt Tuvali

Siteyi görsel olarak kurun; görsellerini, animasyonlarını, videolarını ve sunumlarını aynı panelde hazırlayın.

<p align="center">
  <img src=".github/readme/artifact-canvas.webp" width="100%" alt="Yapıt Tuvali'nde açık bir afiş: telefon çerçevesinin içinde bir kafe sitesi, solda araçlar, sağda çerçevenin ayarları; yanında hazır tasarımlardan dördü">
</p>
<p align="center"><sub>Yapıt Tuvali: hazır bir tasarım açıldı, telefonuna sitenin bir sayfası yerleştirildi.</sub></p>

* **Sayfa Tasarım Stüdyosu:** Bootstrap 5 ya da kendi CSS'inizle sürükle-bırak sayfalar; görünümler ve renk paletleri, arka plan katmanları (renk, gradyan ve görsel), ortak bileşenler, etkileşimler (giriş efektleri, üzerine gelme ve tıklama, sabitleme, paralaks), videolu giriş alanları ve her ekranın ihtiyacı olan genişlikte AVIF ya da WebP olarak gönderilen duyarlı görseller. Tuvalin yanındaki kod editörü sayfanın HTML'ini ve tasarımın CSS ve JS dosyalarını açar; Emmet ile bul ve değiştir de içinde.
* **Özenle yayınlayın:** taslaklar, önceki her yayını sayfayla karşılaştırıp geri yükleyen sürüm geçmişi, sayfanın yayına girip çıkacağı zaman, A/B deneyleri, seçilen kitlelere özel içerik ve incelemecilerin sayfalara yorum iğnelediği, bağlantıyla paylaşılan tıklanabilir prototipler.
* **Hızlı başlayın:** siteyi birkaç kelimeyle anlatın; Pinegrap sayfaları planlar, sonra menü, üst ve alt bilgi ve temayla birlikte taslak bir tasarım olarak yapar. Ya da her biri canlı önizlemeli 50'den fazla tasarım şablonundan (Online Mağaza, Restoran, Otel, Klinik, Hukuk Bürosu, Haber Portalı, Online Kurslar ve daha fazlası) birini seçin, bir HTML / ZIP tasarımı ya da WordPress, WooCommerce, Shopify, Squarespace (sayfalar, yazılar ve ürünler), Webflow veya Wix (koleksiyonlar ve ürünler) dışa aktarımını içe alın.
* **Yapıt Tuvali:** Pinegrap'in sıfırdan yazılmış kendi görsel editörü; bir görselin düzenlendiği her yerde kullanılır. Fotoğraf ve vektör araçları, katmanlar ve gruplar, Arka planı kaldır, bir alanı pikselleştiren, bulanıklaştıran ya da örten karartma, SVG açma ve kaydetme, kırktan fazla hazır tasarım, katman katman açılan Canva tasarımları (.pptx), metin stilleri ve yazı tipi eşleri, ikonlar, Unsplash ve Openverse'ten fotoğraflar; bir tasarım tek tıkla başka boyutlara uyarlanır.
* **Animasyon, video ve sunum:** zaman çizelgesinde canlanan katmanlar, zaman akarken katmanı sürükleyerek kaydedilen hareketler, videodaki bir alanı takip eden katman, müzik ve sesler. Sonuç GIF, animasyonlu WebP, APNG, MP4 ya da WebM olarak kaydedilir; sahneler PowerPoint (.pptx) sunumu olarak kaydedilir.
* **Her dilde görseller:** Yapıt Tuvali görselindeki metinler siteyle birlikte çevrilir ve her dilin sayfası, çevrilmiş metinlerle yeniden çizilmiş kendi görselini gösterir.
* **Dosyalar:** Word, Excel ve PowerPoint önizlemeli dosya yöneticisi (Word ve Excel dosyaları düzenlenebilir de), her ekranda dosya, görsel ve sayfa için tek seçici, Google Drive, OneDrive ve Dropbox'tan dosya seçme ve S3 uyumlu depolama.

### E-ticaret ve ERP

Kendi mağazanızda ve pazaryerlerinde satın, muhasebeyi aynı veritabanında tutun.

* **Katalog:** varyantlar, başka ürünlerden oluşan paketler, depo ve mağaza bazında stok, indirimin yanında gösterilen önceki en düşük fiyat, ürün soruları, doğrulanmış alıcı yorumları, favori listeleri ve stoğa gelince e-posta.
* **Satış:** kampanyalar, kuponlar, hediye kartları ve mağaza kredisi, kayıtlı kartlardan çekilen abonelikler, bağlantı olarak gönderilen sepet teklifleri, alıcının para birimi, yuvarlaması ve sabit fiyatlarıyla pazarlar, alıcının ülkesine göre AB KDV oranı ve tek durak (OSS) raporu.
* **Ödemeler:** Stripe (3-D Secure'lu kart, Apple Pay, Google Pay, iDEAL, Bancontact, EPS, Przelewy24, Klarna, Afterpay / Clearpay), PayPal, iyzico ve PayTR; tezgâh için satış noktası ekranı.
* **Kargo ve iadeler:** Shippo, Sendcloud ve diğer servislerle kargo etiketleri, kurye çağırma ve gümrük bilgileri, ödeme sayfasında canlı kargo ücretleri, misafirler için kargo takibi ve ödeme sağlayıcısı üzerinden geri ödemeli müşteri iadeleri.
* **Pazaryerleri ve beslemeler:** stok, fiyat ve siparişleri eşitlenen Amazon, eBay, Etsy, TikTok Shop, Trendyol ve n11 satışı; Google Merchant Center ve yapay zekâ alışveriş asistanları için günlük ürün beslemeleri.
* **ERP:** müşteri ve tedarikçi carileri, faturalar, teklifler, irsaliyeler, satın alma siparişleri, stok, kasa ve banka, raporlar. Web siparişleri ödendiğinde ya da kargolandığında kendiliğinden faturalanır; Xero senkronizasyonu; Logo İşbaşı ya da Paraşüt üzerinden e-Fatura / e-Arşiv.

### Çalışma Alanı

Ekibin ve yapay zekâ ajanlarının site üzerinde birlikte çalıştığı yer.

* **Kanallar ve görevler:** görevleri, kararları ve dosyalarıyla ekip kanalları, planlama panosu, takvim, onaylar, zaman takibi, müşteriler için misafir odaları ve bir kaydı kanaldan değiştiren `/price` ve `/stock` gibi komutlar.
* **Arama ve e-posta:** ekran paylaşımlı, misafirlerin bağlantıyla katılabildiği dört kişiye kadar sesli ve görüntülü aramalar; gelen e-postaları kanala getiren posta kutuları ve yanıtlayıp iletmek için E-postalar ekranı.
* **Notlar:** PIN kilitli kişisel ve paylaşılan not grupları, Notion ve OneNote sayfaları, Obsidian, Notion, Joplin ya da Bear'den alınan ve Markdown olarak dışa verilen notlar.
* **Tablolar ve akışlar:** türlü sütunları, aramaları, toplamları ve pano görünümüyle iş akışı tabloları; tuval üzerinde kutu ve oklarla çizilen, döngüleri, Pinegrap AI adımları ve MCP araç adımları olan, çalışırken kutu kutu izlenen akışlar.
* **Ajanlar:** Pinegrap AI, Claude ya da kendi ajanlarınız kanallarda cevap verir, görev üstlenir, tablolara bağlı canlı sayfalar ve tuvaller hazırlar. Her ajan izin verilen risk seviyesi içinde çalışır ve değişiklikleri 7 gün geri alınabilir.

### Bağlantılar ve yapay zekâ entegrasyonları

Zaten kullandığınız yapay zekâ uygulamalarına ve servislere açık.

* **MCP sunucusu ve OAuth 2.1:** Claude, ChatGPT ve diğer yapay zekâ uygulamaları siteye kişinin kendi yetkileriyle bağlanır; sayfalar, mağaza, ERP ve Çalışma Alanı genelinde yüzlerce araçla çalışır.
* **Dış API:** izinli anahtarlar, OpenAPI tanımı, webhook'lar ve panelden olay abonelikleri açılan hazır otomasyon platformu bağlantıları.
* **Bağlı servisler:** e-posta ve Google Drive, OneDrive ya da Dropbox'a yedek için Google ve Microsoft hesapları; Google Analytics, Search Console ve Merchant Center; uyarılar için Slack, Microsoft Teams ve Telegram; Çalışma Alanı'na tek tıkla eklenen GitHub, Notion, Linear ve diğer MCP sunucuları; adres otomatik tamamlama, Cloudflare Turnstile ve hCaptcha, SMS sağlayıcıları, MailChimp ve Cloudflare.
* **Üründe yapay zekâ:** Yapay zekâ ile yaz, Pinegrap AI ya da tarayıcının kendi yapay zekâsıyla ürün açıklamalarını, sayfa başlık ve açıklamalarını taslak olarak yazar; asistanlar sesli mesajlara sesli cevap verir; site llms.txt yayınlar ve yapay zekâ tarayıcıları için kurallar koyar; Ziyaretçiler ekranı siteyi hangi yapay zekâ tarayıcılarının okuduğunu ve yapay zekâ asistanlarının gönderdiği ziyaretleri gösterir.

### Ayrıca

* **İçerik:** sayfalar, blog, foto galeriler, menüler, yorumlar, koşullu alanlı, adımlı ve ödeme adımlı formlar, çift onaylı abonelik, rezervasyonlu takvimler, randevu alma, ilerlemeli ve sertifikalı online kurslar, site içi arama, sayfalar için gözden geçirme tarihleri, Geri Dönüşüm Kutusu ve Mastodon ile Fediverse'ten takip edilen yazılar.
* **Çok dilli siteler:** sayfalar, mağaza, formlar, e-postalar ve görsellerin içindeki metinler `/en/` gibi bir önek altında başka dillerde sunulur; birden çok çeviri motoruyla Çeviriler ekranı ve otomatik dil yönlendirme.
* **Giriş, güvenlik ve gizlilik:** Google, Microsoft ya da Apple ile giriş, iki adımlı giriş ve geçiş anahtarları (passkey), roller, bot denetimi, hız sınırları, ülke kısıtlaması ve güvenlik başlıklarıyla yerleşik web uygulama güvenlik duvarı, imzalı yazılım güncellemeleri ve KVKK ve GDPR talepleri için kişisel veri dışa aktarma ve silme.
* **Operasyon:** gerçek kullanıcı sayfa hızıyla Ziyaretçiler özeti, SEO puanı, gecelik erişilebilirlik raporu (WCAG 2.2), yerleşik sayfa önbelleği, 404 kayıtlı yönlendirmeler, operasyon uyarıları, tek tıkla onarımlarıyla Sistem Durumu, uzak kopyalı zamanlanmış yedekler ve her güncellemeden önce yedek, bakım modu.
* **Yönetim paneli:** İngilizce, Türkçe, Almanca, İspanyolca ve Fransızca, uygulama olarak kurulabilir, herkesin kendine göre düzenlediği bir pano ve her ekranda o ekranın pinegrap.com'daki dokümantasyonunu açan "?" düğmesi.

### Gururla monolitik

* **Composer yok, build pipeline yok, `node_modules` yok.** Dosyaları yükle, kurulumu çalıştır, bitti.
* **Tek kod tabanı, tek dağıtım.** Her şey birlikte gelir ve sürümlü yükseltme adımlarıyla birlikte güncellenir.
* **PHP'nin çalıştığı her yerde çalışır.** Kökleri 2001'e uzanan, gerektiğinde hâlâ düz FTP ile dağıtılabilen bir üretim kod tabanı.

---

## Ekran görüntüleri

<table>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/dashboard.webp" alt="Pano: günün siparişleri ve ziyaretleri, hedefler ve Sistem Durumu">
      <p align="center"><sub>Pano: günün rakamları, hedefler ve Sistem Durumu</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/workspace.webp" alt="Çalışma Alanı: mesajlarıyla bir ekip kanalı; pano, kararlar ve dosyalar sekmeleri">
      <p align="center"><sub>Çalışma Alanı: görevleri, kararları ve dosyalarıyla ekip kanalları</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/orders.webp" alt="Siparişler ekranı: satış toplamları, en çok satan ürünler grafiği, ödeme yöntemleri ve sipariş listesi">
      <p align="center"><sub>Satış grafikleri ve süzgeçleriyle siparişler</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/erp-dashboard.webp" alt="ERP özeti: alacaklar, borçlar, aylık satış ve kâr, kasa ve banka">
      <p align="center"><sub>ERP: kasa, banka ve alacaklar</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src=".github/readme/workspace-board.webp" alt="Planlama panosu: ekipteki her kişinin haftalık işleri ve doluluk oranı">
      <p align="center"><sub>Planlama panosu: herkesin haftası ve doluluğu</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/page-designer.webp" alt="Sayfa Tasarım Stüdyosu: solda parçalar, tuvalde sayfa, sağda seçilen başlığın ayarları">
      <p align="center"><sub>Sayfa Tasarım Stüdyosu</sub></p>
    </td>
  </tr>
</table>

<p align="center">
  <img src=".github/readme/phones.webp" width="100%" alt="Dört telefon: bir mağaza, pano, bir seyahat sitesi ve bir Çalışma Alanı kanalı">
</p>
<p align="center"><sub>Telefonda: bir mağaza, pano, bir seyahat sitesi ve Çalışma Alanı</sub></p>

<details>
<summary><strong>Diğer ekranlar</strong></summary>
<br>

<table>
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
      <img src=".github/readme/erp-invoices.webp" alt="Faturalar listesi: numara, tarih, vade, cari, durum ve kalan tutar">
      <p align="center"><sub>ERP faturaları</sub></p>
    </td>
    <td width="50%" valign="top">
      <img src=".github/readme/dashboard-visitor-map.webp" alt="Pano: günün rakamları, ziyaret haritası, hedefler ve son siparişler">
      <p align="center"><sub>Pano ve ziyaret haritası</sub></p>
    </td>
  </tr>
</table>

</details>

---

## Sık sorulanlar

**E-ticaret içinde mi geliyor, eklenti mi gerekiyor?**<br>
İçinde geliyor. Varyantlar, kuponlar, hediye kartları, abonelikler ve satış noktası ekranı, sayfalar ve blogla aynı kurulumda.

**Paylaşımlı hostingde çalışan ücretsiz bir PHP e-ticaret scripti mi?**<br>
Evet. PHP 7.1 ya da üstü ve MySQL olan sıradan bir cPanel hesabı yeter. Aylık ücret ve satıştan komisyon yok. Ödeme kuruluşunuz kendi komisyonunu yine alır.

**SSH, Composer ya da Node.js gerekiyor mu?**<br>
Hayır. Dosyaları FTP ile yükleyin, kurulumu tarayıcıda açın.

**iyzico, PayTR, Trendyol ve n11 var mı?**<br>
Dördü de var. Ödemeyi iyzico ya da PayTR ile alırsınız. Trendyol ve n11'de stok, fiyat ve sipariş mağazanızla birlikte yürür.

**E-fatura kesebilir miyim?**<br>
Evet, Logo İşbaşı ya da Paraşüt hesabınız üzerinden. Cari, fatura, teklif, irsaliye, stok, kasa ve banka aynı panelde.

**Claude ya da ChatGPT siteme bağlanabilir mi?**<br>
Evet. MCP sunucusu yazılımın parçası. Yapay zekâ uygulamasından kendi sitenizde oturum açarsınız, sizin yetkinizin dışına çıkamaz.

**WordPress ya da WooCommerce sitemi taşıyabilir miyim?**<br>
Yazılar, sayfalar, yorumlar, ürünler ve kategoriler dışa aktarma dosyalarından gelir, görseller ve dosyalar eski site yayındayken oradan alınır. Yazı, sayfa ve ürünlerin eski adresleri yönlendirilir. Shopify, Squarespace, Webflow ve Wix dosyaları da okunur.

**Windows Server ve IIS üzerinde çalışır mı?**<br>
Evet, URL Rewrite modülüyle. `web.config` dosyasını kurulum yazar.

**Ne ücretsiz, ne ücretli?**<br>
Bu yanıtlarda adı geçen özelliklerin hepsi ücretsiz. Pinegrap Premium ayrı ve ücretli bir lisans. Pinegrap AI, 3D çizimler ve Site bekçisi onunla gelir.

---

## Sistem gereksinimleri

| | |
|---|---|
| **PHP** | 7.1'den 8.6'ya kadar. Her değişiklik PHP 7.1 ve 8.6'da test edilir. Canlı bir site için güvenlik güncellemesi almaya devam eden bir PHP sürümü kullanın. |
| **Veritabanı** | MySQL 5.7 veya üstü ya da MariaDB 10.2 veya üstü (kurulum MySQL 5.6 ve MariaDB 10.1'i kabul etmez) |
| **Web sunucusu** | `mod_rewrite` ile Apache ya da LiteSpeed, URL Rewrite ile Microsoft IIS ya da nginx |
| **PHP eklentileri** | `mysqli`, `mbstring`, `openssl`, `curl` ile çoğu sunucuda zaten açık olan `json`, `session` ve `ctype` (kurulum eksik olanın adını söyler); görseller için GD ya da Imagick; güncelleme, yedek ve içe aktarma için `zip` |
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
2. `https://alan-adiniz.com/pinegrap/install/` adresini açın ve beş adımı izleyin: **Dil** (yönetim panelinin dili ve yeni bir site ya da sunucudaki bir yedek veya zip dosyası), **Veritabanı**, **Yönetici** (ilk hesap), **Tasarım** (başlangıç sitesi ya da bir tasarım şablonu; yedekten kurarken atlanır) ve kurulumu başlatan **Özet**.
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

`http://localhost:8080/pinegrap/install/` adresini açın ve kurulum sihirbazını çalıştırın. Veritabanı adımında **Veritabanı sunucusu** alanına `db` yazın; veritabanı adı, kullanıcı adı ve parola `pinegrap` (ya da `PG_DB_NAME`, `PG_DB_USER` ve `PG_DB_PASSWORD` ile verdikleriniz).

**Sihirbazsız:** ilk yöneticiyi ilk başlatmadan önce verin, başlangıç sitesi sizin yerinize kurulsun:

```bash
PG_INSTALL_ADMIN_EMAIL=siz@example.com PG_INSTALL_ADMIN_PASSWORD='<parolanız>' \
PG_INSTALL_STARTER=turkish_default \
  docker compose -f docker/docker-compose.yml up -d
docker compose -f docker/docker-compose.yml logs install
```

Parola en az 10 karakter olmalı, bir büyük harf, iki rakam ve bir simge içermelidir; daha zayıf bir parolayla hiçbir şey kurulmaz ve günlük bunu yazar.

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
