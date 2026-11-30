<?php

use furkankadioglu\eFatura\Exceptions\ApiException;
use furkankadioglu\eFatura\InvoiceManager;
use furkankadioglu\eFatura\Models\Country;
use furkankadioglu\eFatura\Models\CurrencyType;
use furkankadioglu\eFatura\Models\Invoice;
use furkankadioglu\eFatura\Models\InvoiceType;
use furkankadioglu\eFatura\Models\UnitType;

require __DIR__ . '/../vendor/autoload.php';

$client = new InvoiceManager();

// Production environment
// $client->setUsername("XXXX")->setPassword("XXXX");

// Test Environment
$client->setDebugMode(true)->setTestCredentials();

try {
    $client->connect();

    echo "<h1>Credentials</h1><pre>";
    print_r($client->getCredentials());
    echo "</pre>";

    echo "<h1>Main Tree Menu</h1><pre>";
    print_r($client->getMainTreeMenuFromAPI());
    echo "</pre>";

    $today = date("d/m/Y");

    echo "<h1>Invoices List</h1><pre>";
    print_r($client->getInvoicesFromAPI($today, $today));
    echo "</pre>";

    $fatura_detaylari = [
        "belgeNumarasi" => "", // Yeni faturada boş bırakın
        "faturaTarihi" => $today,
        "saat" => date("H:i:s"),
        "paraBirimi" => CurrencyType::TURK_LIRASI,
        "dovzTLkur" => "0",
        "faturaTipi" => InvoiceType::SATIS,
        "vknTckn" => "11111111111",
        "aliciUnvan" => "",
        "aliciAdi" => "FURKAN",
        "aliciSoyadi" => "KADIOGLU",
        "vergiDairesi" => "MALTEPE",
        "ulke" => Country::TURKIYE,
        "bulvarcaddesokak" => "DENEME SK. DENEME MAH.",
        "sehir" => " ",
        "malHizmetTable" => [],
        "tip" => "İskonto",
        "matrah" => 150,
        "malhizmetToplamTutari" => 150,
        "toplamIskonto" => "0",
        "hesaplanankdv" => 20,
        "vergilerToplami" => 20,
        "vergilerDahilToplamTutar" => 170,
        "odenecekTutar" => 170,
        "not" => "Örnek fatura",
    ];

    // Farklı KDV oranlı iki kalem: portal fatura altında her oranı ayrı gösterir.
    $fatura_detaylari["malHizmetTable"][] = [
        "malHizmet" => "Yazılım Geliştirme",
        "miktar" => 1,
        "birim" => UnitType::ADET,
        "birimFiyat" => "100",
        "fiyat" => "100",
        "iskontoArttm" => "İskonto",
        "iskontoOrani" => 0,
        "iskontoTutari" => "0",
        "iskontoNedeni" => "",
        "malHizmetTutari" => "100",
        "kdvOrani" => 10,
        "kdvTutari" => "10",
        "vergininKdvTutari" => "0",
    ];
    $fatura_detaylari["malHizmetTable"][] = [
        "malHizmet" => "Kargo",
        "miktar" => 1,
        "birim" => UnitType::ADET,
        "birimFiyat" => "50",
        "fiyat" => "50",
        "iskontoArttm" => "İskonto",
        "iskontoOrani" => 0,
        "iskontoTutari" => "0",
        "iskontoNedeni" => "",
        "malHizmetTutari" => "50",
        "kdvOrani" => 20,
        "kdvTutari" => "10",
        "vergininKdvTutari" => "0",
    ];

    $inv = new Invoice();
    $inv->mapWithTurkishKeys($fatura_detaylari);

    echo "<h1>Invoice Details JSON</h1><pre>";
    echo json_encode($inv->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    echo "</pre>";

    // Taslağı oluştur; GİB'in ürettiği ETTN $inv nesnesine yazılır.
    $client->setInvoice($inv)->createDraftBasicInvoice();

    echo "<h1>ETTN</h1><pre>" . $inv->getUuid() . "</pre>";

    // ETTN ile daha sonra aynı faturaya ulaşmak:
    $oldInvoice = (new Invoice())->setUuid($inv->getUuid());
    $client->setInvoice($oldInvoice);

    echo "<h1>Get An Invoice Details From API</h1><pre>";
    echo json_encode($client->getInvoiceFromAPI(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    echo "</pre>";

    // Taslağın zip (XML + HTML) halini sunucuya kaydet
    $path = $client->saveInvoiceZip(sys_get_temp_dir(), null, false);
    echo "<h1>Zip</h1><pre>" . $path . "</pre>";

    echo "<h1>Invoice HTML</h1>";
    echo $client->getInvoiceHTML(null, false);

    // Canlı ortamda SMS ile imzalama (test ortamında desteklenmez):
    // $oid = $client->sendSMSVerification();
    // $client->verifySMSCode($kod, $oid, $inv);

    // Kullanıcı bilgileri
    // $userInformations = $client->getUserInformationsData();
    // $client->sendUserInformationsData($userInformations->setUnvan("XYZ Yazılım"));
} catch (ApiException $e) {
    echo "<h1>Hata</h1><pre>" . htmlspecialchars($e->getMessage()) . "\n";
    print_r($e->getResponseData());
    echo "</pre>";
}
