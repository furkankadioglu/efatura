# 🧾 eFatura

Bu kütüphane, PHP aracılığıyla GİB e-Arşiv Portal üzerinden fatura oluşturma, düzenleme, imzalama gibi işlemleri yapabilmenize olanak sağlar. Tamamen ücretsizdir.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/furkankadioglu/efatura.svg?style=flat-square)](https://packagist.org/packages/furkankadioglu/efatura)
![](https://github.com/furkankadioglu/efatura/workflows/Check%20Tests/badge.svg?branch=master)
[![Total Downloads](https://img.shields.io/packagist/dt/furkankadioglu/efatura.svg?style=flat-square)](https://packagist.org/packages/furkankadioglu/efatura)
[![License](https://poser.pugx.org/furkankadioglu/efatura/license.svg)](https://packagist.org/packages/furkankadioglu/efatura)
[![Open issues](https://img.shields.io/github/issues-raw/furkankadioglu/efatura.svg)](https://github.com/furkankadioglu/efatura/issues)
[![GitHub stars](https://img.shields.io/github/stars/furkankadioglu/efatura.svg)](https://github.com/furkankadioglu/efatura/stargazers)

### 🚩Kurulum

**Gereksinimler:** PHP 7.2.5 veya üstü (PHP 8.x dahil), `ext-json`.

    composer require furkankadioglu/efatura

PDF çıktısı (`getInvoicePDF()`) kullanacaksanız mPDF'i de kurun (zorunlu bağımlılık değildir):

    composer require mpdf/mpdf

**Kendi verileriniz ile test etmek için:** https://earsivportal.efatura.gov.tr/intragiris.html

**Test hesaplarıyla test etmek için:** https://earsivportaltest.efatura.gov.tr/login.jsp

Sürümler arası değişiklikler için [CHANGELOG.md](CHANGELOG.md) dosyasına bakın.

### ⚠️ Bilinmesi Gerekenler

- **Kütüphane yalnızca e-Arşiv Portal'ı kullanır.** Alıcı e-Fatura mükellefiyse GİB `Bu mükellef e-Fatura kullanıcısı.` hatası döner; bu alıcılara e-Arşiv değil e-Fatura kesilmelidir ve bu kütüphane e-Fatura (entegratör) gönderimi yapmaz.
- **ETTN'yi GİB üretir.** GİB yeni taslaklarda istemcinin gönderdiği ETTN'yi kabul etmiyor. `createDraftBasicInvoice()` taslağı oluşturduktan sonra portalın verdiği ETTN'yi bulup fatura nesnesine yazar; `$invoice->getUuid()` ile alabilirsiniz.
- **SMS ile imzalama test ortamında çalışmaz**, GİB test hesaplarında `Bu işlem için yetkiniz yok` döner. SMS yalnızca portalda kayıtlı telefon numarasına gider.
- **İndirme bağlantısı IP'ye bağlıdır.** `getDownloadURL()` ile alınan bağlantı yalnızca oturumu açan sunucudan çalışır; müşteriye bağlantı vermek yerine dosyayı `saveInvoiceZip()` ile sunucuda indirip gönderin.
- **SMS onayı olmadan fatura imzalanamaz.** Portalda SMS'siz (otomatik) imza senaryosu yoktur.
- Sunucunuzdan `400 Bad Request`, `Connection timed out` gibi bağlantı hataları alıyor ama yerelde çalışıyorsanız, sunucu IP'niz GİB tarafından engellenmiş olabilir. `cURL error 60` / `cURL error 35` hataları ise sunucunuzun SSL (CA sertifikası / OpenSSL) ayarlarıyla ilgilidir.
- Portalın resmi bir API dokümantasyonu yoktur; kütüphane portalın web arayüzünün kullandığı servisleri kullanır. GİB bu servisleri haber vermeden değiştirebilir.

### 📲 Destek ve Sorular

Eğer bir sorun yaşıyorsanız lütfen [buradan](https://github.com/furkankadioglu/efatura/issues/new "buradan") bir kayıt oluşturun. Kayıt açarken kullandığınız sürümü, PHP sürümünü ve GİB'in döndürdüğü hata mesajını (`ApiException::getResponseData()`) eklerseniz sorun daha hızlı çözülür. Kişisel bilgilerinizi (VKN, telefon, şifre) paylaşmayın.

Proje tamamen açık kaynak olduğundan dolayı, projeninin devamlılığı/düzenlemeleri ve hata çözümleri de yine topluluk tarafından yapılmaktadır. Projeyi başlatan kişinin ücretli veya ücretsiz bir destek çözümü bulunmamaktadır, bu sebeple lütfen sosyal medyadan temasa geçmeyin. Anlayışınız ve saygınız için teşekkür ederiz.

### 🚩Özellikler

- eArşiv oturumunu açma ve sonlandırma.
- Taslak fatura oluşturma (ETTN'yi portaldan otomatik alır).
- İki tarih arası fatura sorgulama, adınıza düzenlenen faturaları sorgulama.
- Fatura detaylarını, HTML çıktısını ve indirme adresini alma.
- Faturayı zip (XML + HTML) olarak sunucuya indirme.
- Faturayı PDF olarak çıktı alma (mPDF ile).
- Taslak faturayı silme, imzalanmış fatura için iptal talebi oluşturma.
- SMS ile bir ya da birden fazla faturayı tek seferde imzalama.
- Kullanıcı bilgilerini (şirketinizin temel bilgileri) çekme ve güncelleme.
- Türkçe veya İngilizce anahtarlarla fatura modeli oluşturma.

### 🚩Örnekler

**Giriş**

Bir client oluşturarak genel yapıyı projemize dahil ediyoruz.
```php
use furkankadioglu\eFatura\InvoiceManager;
$client = new InvoiceManager();
```
Giriş bilgilerinizi chain fonksiyonlarla tanımlayabiliyorsunuz, bu production için geçerlidir. Kullanıcı adı ve şifre, e-Arşiv Portal'a giriş yaptığınız bilgilerdir.
```php
// Production environment
$client->setUsername("XXX")->setPassword("YYY");
// VEYA
$client->setCredentials("XXX", "YYY");
```

Alttaki kullanım ile **test modu**nda çalıştırabilir, firmanızın bilgileri olmadan otomatik test girişi yapabilirsiniz. Bu aşamadan sonraki tüm işlemleriniz test hesabıyla gerçekleşir.
```php
// Test Environment
$client->setDebugMode(true)->setTestCredentials();
```
Ayrıca bilgilerinizi görüntülemek isterseniz:
```php
$client->getCredentials();
```

Bilgilerimizi tanımladıktan sonra giriş yapıp token almak içinse (bu işlem olmadan diğer adımlara geçilemez):
```php
$client->connect(); // InvoiceManager döndürür
$token = $client->getToken();
```

Proxy, zaman aşımı gibi ayarlar için kendi Guzzle istemcinizi verebilirsiniz:
```php
$client = new InvoiceManager(new \GuzzleHttp\Client(["timeout" => 30, "proxy" => "http://..."]));
```

**Hata Yönetimi**

GİB'in döndürdüğü hatalar `ApiException` olarak fırlatılır. Mesaj, portalın açıklamasını içerir; ham yanıta `getResponseData()` ile ulaşabilirsiniz.
```php
use furkankadioglu\eFatura\Exceptions\ApiException;

try {
    $client->connect();
    $client->createDraftBasicInvoice($inv);
} catch (ApiException $e) {
    echo $e->getMessage();          // Örn: "Fatura oluşturulamadı: ..."
    print_r($e->getResponseData()); // GİB'in ham yanıtı
}
```

**Faturalandırma**

Faturaların listelenmesi aşağıdaki şekilde yapılıyor:
```php
// Tüm faturaları listele (eskiden yeniye). Her satırda ettn, belgeNumarasi ve
// onayDurumu ("Onaylandı", "Onaylanmadı", "Silinmiş") bulunur.
$client->getInvoicesFromAPI("01/01/2020", "08/02/2020");
$faturalar = $client->getInvoices();
```
Adınıza düzenlenen faturaları sorgulamak için:
```php
$client->getInvoicesMeFromAPI("01/01/2026", "31/01/2026");
```

Yeni bir fatura oluşturmak isterseniz, kullanım alışkanlığı olarak İngilizceye alışmışlar için iki farklı yöntem var, ilk aşamada Türkçe'den gidelim.

Örnek olarak şu şekilde bir fatura oluşturabiliriz:
```php
$fatura_detaylari  = [
"belgeNumarasi"  =>  "", // Yeni faturada boş bırakın
"faturaTarihi"  =>  "08/02/2020",
"saat"  =>  "09:07:48",
"paraBirimi"  =>  "TRY",
"dovzTLkur"  =>  "0",
"faturaTipi"  =>  "SATIS",
"hangiTip"  =>  "5000/30000",
"vknTckn"  =>  "11111111111",
"aliciUnvan"  =>  "FURKAN KADIOGLU",
"aliciAdi"  =>  "FURKAN",
"aliciSoyadi"  =>  "KADIOGLU",
"binaAdi"  =>  "", // Zorunlu değil
"binaNo"  =>  "", // Zorunlu değil
"kapiNo"  =>  "", // Zorunlu değil
"kasabaKoy"  =>  "", // Zorunlu değil
"vergiDairesi"  =>  "MALTEPE",
"ulke"  =>  "Türkiye",
"bulvarcaddesokak"  =>  "DENEME SK. DENEME MAH.",
"mahalleSemtIlce"  =>  "", // Zorunlu değil
"sehir"  =>  " ",
"postaKodu"  =>  "", // Zorunlu değil
"tel"  =>  "", // Zorunlu değil
"fax"  =>  "", // Zorunlu değil
"eposta"  =>  "", // Zorunlu değil
"websitesi"  =>  "", // Zorunlu değil
"iadeTable"  => [], // Zorunlu değil
"ozelMatrahTutari"  =>  "0", // Zorunlu değil
"ozelMatrahOrani"  =>  0, // Zorunlu değil
"ozelMatrahVergiTutari"  =>  "0", // Zorunlu değil
"vergiCesidi"  =>  " ", // Zorunlu değil
"malHizmetTable"  => [],
"tip"  =>  "İskonto",
"matrah"  =>  100,
"malhizmetToplamTutari"  =>  100,
"toplamIskonto"  =>  "0",
"hesaplanankdv"  =>  20,
"vergilerToplami"  =>  20,
"vergilerDahilToplamTutar"  =>  120,
"odenecekTutar"  =>  120,
"not"  =>  "xxx", // Zorunlu değil
"siparisNumarasi"  =>  "", // Zorunlu değil
"siparisTarihi"  =>  "", // Zorunlu değil
"irsaliyeNumarasi"  =>  "", // Zorunlu değil
"irsaliyeTarihi"  =>  "", // Zorunlu değil
"fisNo"  =>  "", // Zorunlu değil
"fisTarihi"  =>  "", // Zorunlu değil
"fisSaati"  =>  " ", // Zorunlu değil
"fisTipi"  =>  " ", // Zorunlu değil
"zRaporNo"  =>  "", // Zorunlu değil
"okcSeriNo"  =>  "" // Zorunlu değil
];
```
Faturayı oluşturmak yetmez tabi, ürün veya hizmet de girmek lazım, o da şu şekilde oluyor.
```php
$fatura_detaylari["malHizmetTable"][] = [
"malHizmet"  =>  "Yazılım Geliştirme",
"miktar"  =>  1,
"birim"  =>  "C62", // UnitType::ADET
"birimFiyat"  =>  "100",
"fiyat"  =>  "100",
"iskontoArttm"  =>  "İskonto", // "İskonto" veya "Arttırım"
"iskontoOrani"  =>  0,
"iskontoTutari"  =>  "0",
"iskontoNedeni"  =>  "",
"malHizmetTutari"  =>  "100",
"kdvOrani"  =>  20,
"kdvTutari"  =>  "20",
"vergininKdvTutari"  =>  "0",
"ozelMatrahTutari" => "0",
];
```

👉 Faturadaki toplamlar (`matrah`, `hesaplanankdv`, `odenecekTutar` vb.) kalemlerle tutarlı olmalıdır; kütüphane hesaplama yapmaz, verdiğiniz değerleri portala iletir. Farklı KDV oranlı kalemlerde her kalemin `kdvOrani` ve `kdvTutari` alanını doğru verirseniz portal fatura altında her oranı ayrı gösterir (örn. `Hesaplanan KDV(%10)` ve `Hesaplanan KDV(%20)`).

👉 `malHizmetTable` kalemleri portala olduğu gibi gönderilir. Tevkifat, ÖTV, konaklama vergisi, özel matrah gibi ek alanları portalın alan adlarıyla kaleme ekleyebilirsiniz. Ek vergiler `V<vergi kodu>Orani`, `V<vergi kodu>Tutari` (ve KDV'ye tabi olanlarda `V<vergi kodu>KdvTutari`) biçimindedir; örneğin ÖTV 1. liste için `V0071Orani` / `V0071Tutari`, KDV tevkifatı için `tevkifatKodu` ile `V9015Orani` / `V9015Tutari`, özel matrah için `ozelMatrahNedeni` / `ozelMatrahTutari`. Emin olmadığınız alanları portalda aynı faturayı oluştururken tarayıcının geliştirici araçlarından görebilirsiniz.

Değişkenler Türkçe olduğundan dolayı **mapWithTurkishKeys** fonksiyonunu kullanıyoruz.
```php
use furkankadioglu\eFatura\Models\Invoice;
$inv  =  new Invoice();
$inv->mapWithTurkishKeys($fatura_detaylari); // Key yapısı türkçe 🇹🇷
// VEYA
$inv->mapWithEnglishKeys($invoice_details); // Key yapısı ingilizce 🇺🇸
```

Sonrasında bunu InvoiceManager'a kayıt etmemiz gerekiyor. O da bu şekilde:
```php
$client->setInvoice($inv);
```
Sonrasında da taslak oluşturuyoruz. GİB'in ürettiği ETTN fatura nesnesine yazılır:
```php
$client->createDraftBasicInvoice();
$ettn = $inv->getUuid(); // Örn: "8751082c-d07f-4915-a268-03d859d5d6ca"
```
ETTN'yi saklayıp daha sonra aynı faturayla işlem yapmak için:
```php
$oldInvoice = (new Invoice())->setUuid($ettn);
$client->setInvoice($oldInvoice);
```

**Kullanıcı Bilgileri**

Bu kısım firmanızın eArşiv'de kayıtlı olan bilgileridir. Bu bilgileri alabilir ve güncelleyebilirsiniz.

👉Aynı zamanda bu bilgileri almak, fatura oluştururken ihtiyaç duyacağınız bir çok veri ihtiyacınızı da karşılar.

```php
$userInformations = $client->getUserInformationsData();
```
Bu işlem size bir adet UserInformations sınıfı döndürür. Bu sınıftaki verilerinizin tamamını set ve get metodlarıyla değiştirebilirsiniz:

```php
// Sadece vknTckn değiştirilemez.
$userInformations = $userInformations->setUnvan("FRKN Yazılım")->setApartmanNo("4");
$apartmanNo = $userInformations->getApartmanNo(); // 4
```

Ayrıca bu sınıfın verilerini toplu olarak almak isterseniz aşağıdaki kullanımı uygulayabilirsiniz, aynı fonksiyon Invoice sınıfı içinde geçerli:

```php
$userInformations->export(); // Array olarak tüm değişkenleri döndürür.
```

Aynı zamanda bu sınıfı kendiniz oluşturabilir ve array olarak veriyi sağlayabilirsiniz. Sonrasında da şu şekilde sunucuya göndeririz:

```php
$client->setUserInformations($userInformations); // Manager'a tanımla.
$client->sendUserInformationsData(); // Sunucuya gönder.
```

### 🚩Fonksiyonel Özellikler
(İndirme/Onaylama/HTML Çıktısını Alma/İptal vb.)

Aşağıdaki metotların hepsi isteğe bağlı olarak bir `Invoice` alır; verilmezse `setInvoice()` ile tanımlanan fatura kullanılır. İkinci parametre (`$signed`) faturanın imzalı (`true`) ya da taslak (`false`) halini ister.

**HTML çıktısını almak için:**
```php
$client->getInvoiceHTML();
$client->getInvoiceHTML($inv, false); // Taslak (imzalanmamış) fatura
```

**Faturayı zip (XML + HTML) olarak sunucuya indirmek için:**
```php
$zipIcerigi = $client->downloadInvoiceZip();
$dosyaYolu = $client->saveInvoiceZip("/tmp/faturalar"); // Klasör verilirse <ettn>.zip olarak kaydeder
```

**PDF çıktısını almak için** (`mpdf/mpdf` gerekir):
```php
$client->getInvoicePDF();                                         // Tarayıcıya basar
$client->getInvoicePDF(null, true, "/tmp/fatura.pdf", "F");       // Dosyaya kaydeder
$pdfIcerigi = $client->getInvoicePDF(null, true, "", "S");        // İçeriği döndürür
```
PDF, portalın HTML çıktısından mPDF ile üretildiği için görünüm portaldaki PDF'ten farklı olabilir. Resmi çıktı için zip içindeki HTML/XML dosyalarını kullanın.

**İndirme linkini almak için:**
```php
$client->getDownloadURL(); // Yalnızca token'ı alan IP'den çalışır
```

**Taslak faturayı silmek için:**
```php
$client->cancelInvoice(null, "Hatalı işlem");
```

**İmzalanmış fatura için iptal talebi oluşturmak için:**
```php
$client->createCancellationRequest(null, "İptal açıklaması");
```

**SMS ile imzalamak için:**
```php
// 1) Portalda kayıtlı telefona SMS gönder, operasyon id'sini sakla.
$oid = $client->sendSMSVerification();

// 2) Kullanıcıdan gelen kodla faturayı/faturaları imzala.
$client->verifySMSCode($kod, $oid, $inv);                 // Tek fatura
$client->verifySMSCode($kod, $oid, [$inv1, $inv2]);       // Birden fazla fatura tek SMS ile
$client->verifySMSCode($kod, $oid, ["ettn-1", "ettn-2"]); // ETTN listesiyle
```
Üçüncü parametre verilmezse en son `getInvoicesFromAPI()` / `getEttnInvoiceFromAPIArray()` ile listelenen faturalardan onaylanmamış olanlar imzalanır:
```php
$client->getEttnInvoiceFromAPIArray("01/01/2026", "31/01/2026", [$ettn1, $ettn2]);
$client->verifySMSCode($kod, $oid);
```
`verifySMSCode()` imza başarılıysa `true` döner.

**Kişi veya kurumun bilgilerini çekmek için:**
```php
$client->getCompanyInfo($TCKimlikNoVeyaVergiNo);
```

**Çıkış yapıp, oturumu kapatmak için:**
```php
$client->logOutFromAPI();
```

**Varolan bir faturayı sorgulamak için:**

Bu servis taslak faturaların düzenlenebilir verisini döndürür; imzalanmış faturalar için `getInvoiceHTML()` ya da `downloadInvoiceZip()` kullanın.
```php
$oldInvoice = new Invoice();
$oldInvoice->setUuid("e8277cfa-4ac9-11ea-a5b5-acde48001122");
$client->setInvoice($oldInvoice)->getInvoiceFromAPI();
// {"faturaUuid":"e8277cfa-4ac9-11ea-a5b5-acde48001122","faturaTarihi":"09\/02\/2020"...
```

### 🚩Alternatif Kullanımlar

**Kısaltılmış Kullanımlar:**

Uzun gelmiş olabilir. 😂 Gayet doğal, chain methodlar ile hayatımızı kolaylaştırıyoruz. Tek satırda işimizi halledelim:
```php
$client->setDebugMode(true) // Test urlsine geçtik
->setTestCredentials() // Test bilgilerini aldık
->connect() // Bilgilerle birlikte sunucuya bağlanıp token aldık.
->setInvoice($inv) // Faturamızı sınıfa tanımladık (Invoice sınıfı kullanılmalı)
->createDraftBasicInvoice() // Taslak faturamızı oluşturduk, ETTN $inv'e yazıldı
->getInvoiceHTML(null, false); // Taslağın HTML çıktısını aldık
```

**Sabit Değişkenler:**

Bir çok farklı veri tipi olduğundan ve önceden bilinmediğinde sorunlar çıkabileceğini düşünerek, bazı ihtiyaç duyulan sabit seçenekler de mevcut. Tüm değişken isimleri eArşiv de görünenlerle birebir yapıldı. Örnekten bazılarını görebilirsiniz:

```php
use furkankadioglu\eFatura\Models\Country;
use furkankadioglu\eFatura\Models\CurrencyType;
use furkankadioglu\eFatura\Models\InvoiceType;
use furkankadioglu\eFatura\Models\UnitType;

$gunBirim = UnitType::GUN; // DAY
$turkLirasi = CurrencyType::TURK_LIRASI; // TRY
$satisFaturasi = InvoiceType::SATIS; // SATIS
$gurcistanUlkesi = Country::GURCISTAN; // Gürcistan
```

**Anahtar Yapısını Değiştirme:**

```php
use furkankadioglu\eFatura\Models\Invoice;
$inv  =  new Invoice();

$invoice_details = [
    "uuid" => $uuid,
    "documentNumber" => $documentNumber,
    "date" => $date,
    "time" => $time,
    "currency" => $currency,
    "currencyRate" => $currencyRate,
    "invoiceType" => $invoiceType,
    "taxOrIdentityNumber" => $taxOrIdentityNumber,
    "invoiceAcceptorTitle" => $invoiceAcceptorTitle,
    "invoiceAcceptorName" => $invoiceAcceptorName,
    "invoiceAcceptorLastName" => $invoiceAcceptorLastName,
    "buildingName" => $buildingName,
    "buildingNumber" => $buildingNumber,
    "doorNumber" => $doorNumber,
    "town" => $town,
    "taxAdministration" => $taxAdministration,
    "country" => $country,
    "avenueStreet" => $avenueStreet,
    "district" => $district,
    "city" => $city,
    "postNumber" => $postNumber,
    "telephoneNumber" => $telephoneNumber,
    "faxNumber" => $faxNumber,
    "email" => $email,
    "website" => $website,
    "refundTable" => $refundTable,
    "specialBaseAmount" => $specialBaseAmount,
    "specialBasePercent" => $specialBasePercent,
    "specialBaseTaxAmount" => $specialBaseTaxAmount,
    "taxType" => $taxType,
    "itemOrServiceList" => $itemOrServiceList,
    "type" => $type,
    "base" => $base,
    "itemOrServiceTotalPrice" => $itemOrServiceTotalPrice,
    "totalDiscount" => $totalDiscount,
    "calculatedVAT" => $calculatedVAT,
    "taxTotalPrice" => $taxTotalPrice,
    "includedTaxesTotalPrice" => $includedTaxesTotalPrice,
    "paymentPrice" => $paymentPrice,
    "note" => $note,
    "orderNumber" => $orderNumber,
    "orderData" => $orderData,
    "waybillNumber" => $waybillNumber,
    "waybillDate" => $waybillDate,
    "receiptNumber" => $receiptNumber,
    "voucherDate" => $voucherDate,
    "voucherTime" => $voucherTime,
    "voucherType" => $voucherType,
    "zReportNumber" => $zReportNumber,
    "okcSerialNumber" => $okcSerialNumber
];

$inv->mapWithEnglishKeys($invoice_details); // Key yapısı ingilizce
```

Bu şekilde de map edebileceğiniz gibi ayrıyetten getter/setter methodları da mevcut, istediğiniz her veriyi düzenleyebilirsiniz:

```php
$inv->setUuid("e8277cfa-4ac9-11ea-a5b5-acde48001122") // Var olan bir faturanın ETTN'si
->setCountry("Türkiye")
->getCurrency();
```

**Toplu veri alımı ve çıkartımı:**

Fatura verisinin değişken değerlerini toplu olarak ekleyebilir veya çıkartabiliriz, şöyle:
```php
    $inv = new Invoice($data); // data arrayinden keylere göre tüm verileri alır.
    $inv->export(); // tüm verileri çıkartır.
```

### 🚩Diğer Konular

**Testleri Çalıştırma:**

```
composer test               # Ağ gerektirmeyen birim testleri
composer test-integration   # GİB test portalına gerçek istek atan testler
```

**Daha Fazla Örnek:**

Daha fazla örneği [buradan](https://github.com/furkankadioglu/efatura/blob/master/example/index.php "buradan") bulabilirsiniz.

**Uyarı**

🚨 Bu paket vergiye tabi olan belge oluşturur, hiç bir sorumluluk kabul edilmez ve ne yaptığınızdan emin olana kadar debugMode açık şekilde test verileriyle işlem yapmanız önerilir.

**Ayrıca**

Bu proje Fatih Kadir Akın'ın [fatura.js](https://github.com/f/fatura "fatura") projesinden yola çıkılarak PHP diline uyarlanarak yapılmıştır. Arda Kılıçdağı'na da ayrıca teşekkürler.
