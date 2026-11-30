# Değişiklik Günlüğü

## 2.0.0 (yayınlanmadı)

Bu sürüm GİB e-Arşiv Portal'daki değişikliklere uyum ve yıllardır biriken
hataların giderilmesi için hazırlandı. Geriye dönük uyumu bozan değişiklikler
**kalın** yazıldı.

### Kurulum
- Paket adı `composer.json` içinde yanlışlıkla `ugurisik/efatura` olmuştu,
  `furkankadioglu/efatura` olarak düzeltildi.
- PHP üst sınırı (`<=8.2.10`) kaldırıldı; PHP 7.2.5 ve üstü (8.x dahil)
  destekleniyor.
- **Guzzle 6 desteği kaldırıldı, en düşük Guzzle sürümü 7.15.2.** Daha eski
  Guzzle ve guzzlehttp/psr7 sürümlerinde bilinen güvenlik açıkları var
  (çerez kapsamı, proxy başlıkları, host doğrulaması vb.).
- **`mpdf/mpdf` artık zorunlu değil.** PDF çıktısı kullanıyorsanız
  `composer require mpdf/mpdf` ile ayrıca kurun.

### Fatura oluşturma
- **GİB yeni taslaklarda istemcinin gönderdiği ETTN'yi kabul etmiyor.**
  `Invoice` artık kendiliğinden UUID üretmiyor; `createDraftBasicInvoice()`
  taslağı ETTN'siz gönderip portalın ürettiği ETTN'yi fatura nesnesine
  yazıyor (`$invoice->getUuid()`).
- **`createDraftBasicInvoice()` hata durumunda `die()` yerine `ApiException`
  fırlatıyor.**

### SMS ile imzalama
- İmza isteği GİB'in beklediği `{belgeTuru, ettn}` biçiminde gönderiliyor.
- `verifySMSCode($kod, $oid, $faturalar)` ile bir ya da birden fazla fatura
  (Invoice, ETTN ya da liste satırı) tek SMS ile imzalanabiliyor.
- Silinmiş/onaylanmış faturalar imzaya gönderilmiyor.
- GİB'in imza başarılı olduğu halde boş `sonuc` döndürdüğü durumda
  faturaların onay durumu kontrol ediliyor.
- `getPhoneNumberFromAPI()` eklendi.

### İndirme, PDF, silme
- `getDownloadURL()` parametreleri doğru kodlanıyor.
- `downloadInvoiceZip()` ve `saveInvoiceZip()` ile fatura sunucuda
  indirilebiliyor (indirme bağlantısı GİB tarafından IP'ye bağlı).
- `getInvoicePDF()` dosya adı ve mPDF çıktı hedefi alabiliyor.
- `cancelInvoice()` silme isteğini ETTN ile gönderiyor.
- İmzalı faturalar için `createCancellationRequest()` eklendi.

### Diğer
- `getInvoicesMeFromAPI()` portalın zorunlu tuttuğu `hourlySearchInterval`
  alanını gönderiyor (önceden `NullPointerException` dönüyordu).
- Guzzle istemcisi doğru yapılandırılıyor, `Referer` seçili ortama göre
  gönderiliyor; kurucuya ya da `setHttpClient()` ile özel istemci verilebiliyor.
- Hata mesajları GİB'in açıklamasını içeriyor; JSON olmayan yanıtlarda
  anlamlı hata veriliyor.
- **`setToken()` artık `$this` döndürüyor**, `getToken()` parametre almıyor.
- `sendSMSVerification()` her zaman portalda kayıtlı numarayı kullanır
  (parametre önceden de dikkate alınmıyordu).
- PHP 8.4+ kullanımdan kaldırma uyarıları giderildi.
- Testler ağdan bağımsız hale getirildi; GİB test portalı testleri
  `composer test-integration` ile ayrıca çalışıyor.
