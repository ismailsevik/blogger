# Self-Hosted Blogger (PHP)

Google'ın **Blogger** (`blogger.com`) platformunun tasarım ve özelliklerini birebir PHP ile yeniden oluşturan, kendi sunucunuzda veya telefonunuzda (KSWEB / Termux / Apache / Nginx / cPanel) sıfır yapılandırma ile çalışan self-hosted blog platformu.

## Öne Çıkan Özellikler (Birebir Blogger)

- **Birebir Blogger Material Design Yönetim Paneli (`/admin/`)**:
  - Üst arama çubuğu, turuncu Blogger logosu, sol çekmece menü, çoklu blog değiştirici (`+ Yeni blog...`) ve `+ YENİ YAYIN` düğmesi.
- **Yayınlar & Sayfalar**:
  - Yayınlananlar, Taslaklar, Planlananlar (ileri tarihli otomatik yayınlama) ve Etiket filtreleme.
  - Toplu işlemler (Etiket uygula, Yayınla, Taslağa döndür, Sil).
  - Gerçek Blogger URL yapısı: `/2026/11/yayin-basligi.html`, `/p/hakkinda.html`, `/search/label/Etiket`.
- **1'e 1 Blogger Yayın Düzenleyici**:
  - **Oluşturma (WYSIWYG)** ↔ **HTML Görünümü** geçişi.
  - Resim yükleme + medya galerisi, YouTube video yerleştirme, bağlantı ekleme, **Atlama Çizgisi (`<!--more-->`)**, otomatik taslak kaydetme, canlı önizleme.
  - Sağ ayar paneli: Etiketler, Yayınlanma tarihi, Özel kalıcı bağlantı, Konum, Arama açıklaması (SEO), Yorum seçenekleri.
- **İstatistikler**:
  - İnteraktif SVG ziyaret grafiği, Bugün / Dün / Bu Ay / Tüm Zamanlar sayaçları, en çok okunan yayınlar, yönlendiren kaynaklar, tarayıcı ve işletim sistemi analizleri.
- **Kazançlar & Ödeme Yöntemleri**:
  - AdSense yayıncı kimliği, dinamik `/ads.txt` ve reklam alanları.
  - Türkiye ve dünya ödeme yöntemleri entegrasyonu (**iyzico**, **PayTR**, **Shopier**, **Papara**, **Havale/EFT/FAST IBAN**, **Stripe**, **PayPal**, **Coinbase Commerce**) ve **Ödeme (Payment)** widget'ı.
- **Yorumlar & Yorumcu Engelleme**:
  - İç içe yanıtlanabilir (threaded) yorumlar, denetim (onay), spam filtresi, panelden hızlı yanıt ve kötü niyetli yorumcuları e-posta/IP bazlı engelleme.
- **Yerleşim (Görsel Gadget Yöneticisi)**:
  - **Playlist (Döngülü Ses/Video Oynatıcı)**, **Ödeme**, **E-posta ile Takip Et**, HTML/JavaScript, Blog Arşivi, Etiketler, Popüler Yayınlar, Arama, Sayfalar, Resim, Metin, Bağlantı Listesi, İstatistik Sayacı, RSS/Abone Ol ve daha fazlası.
- **GitHub Otomatik Güncelleme (`Ayarlar → Sistem Güncellemesi`)**:
  - Hosting üzerinde kurulu sürümler GitHub'daki yeni sürümleri (Release veya branch commit) otomatik denetler.
  - Yeni sürüm yayınlandığında **Ayarlar → Sistem Güncellemesi → Şimdi Güncelle** butonuyla tek tıkla güncellenir; `data/`, `uploads/`, veritabanı ve yerel ayarlarınız korunur.
- **Tema (6 Blogger Teması + Tema Tasarımcısı)**:
  - **Contempo**, **Soho**, **Emporio**, **Notable**, **Essential (Basit)** ve **Awesome Dark**.
  - Renk/yazı tipi özelleştirici, HTML/CSS şablon düzenleyici, tema yedekleme ve geri yükleme.
- **Ayarlar, Kalıcı Linkler, SMTP & SEO**:
  - **Kalıcı Bağlantı (Permalink) Yapılandırması:** Klasik Blogger (`/YYYY/MM/slug.html`), `/YYYY/MM/DD/slug.html`, `/slug.html`, `/slug`, `/post/ID` veya özel şablon (`/{year}/{month}/{slug}.html`).
  - **E-posta & Hosting SMTP Ayarları + Follow by Email:** Saf PHP SMTP (TLS/SSL/Plain) + `PHP mail()` desteği, test e-postası gönderme, çift doğrulama (double opt-in), tek tıkla abonelikten çıkma ve yeni yayında abonelere otomatik e-posta bildirimi.
  - **Yapay Zeka Tarayıcıları (`llms.txt` / `lllm.txt`):** Otomatik veya özel olarak düzenlenebilir `/llms.txt` ve `/lllm.txt` desteği.
  - Çoklu kullanıcı/yazar yönetimi, 301/302 özel yönlendirmeler, dinamik `/robots.txt`, `/sitemap.xml`, `/feeds/posts/default` (Atom 1.0 & `?alt=rss` RSS 2.0).
  - **Gerçek Google Blogger `.xml` yedeğini doğrudan içe aktarma** ve XML dışa aktarma!
- **Okuma Listesi**:
  - Diğer blogların RSS/Atom akışlarını panel içinden takip etme.

---

## Hızlı Kurulum

### 1. Android (KSWEB) veya Apache / cPanel
1. `Blogger` klasörünü sunucunuzun kök dizinine (ör. `/sdcard/htdocs/Blogger` veya `public_html/`) kopyalayın.
2. Tarayıcıdan `http://localhost:8080/Blogger/install.php` adresine giderek sistem kontrolünü yapın (SQLite veritabanı otomatik oluşturulur).
3. `http://localhost:8080/Blogger/admin/` adresinden giriş yapın.

### 2. PHP Dahili Sunucu (Termux / Linux / PC)
```bash
cd Blogger
php -S 0.0.0.0:8080 router.php
```
Tarayıcıda `http://localhost:8080` (Blog) ve `http://localhost:8080/admin/` (Yönetim Paneli) adreslerini açın.

### Varsayılan Giriş Bilgileri
- **E-posta:** `admin@blogger.local`
- **Şifre:** `blogger123`

> Giriş yaptıktan sonra **Ayarlar → İzinler → Blog yöneticileri ve yazarları** menüsünden şifrenizi hemen değiştirebilirsiniz.

### MySQL / MariaDB Kullanmak İsterseniz
Varsayılan olarak sıfır kurulumlu **SQLite** (`data/blogger.sqlite`) kullanılır. MySQL kullanmak için `config.php` dosyasındaki `DB_DRIVER` değerini `'mysql'` yapıp veritabanı bilgilerinizi girmeniz yeterlidir.
