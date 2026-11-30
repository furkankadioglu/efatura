<?php

namespace furkankadioglu\eFatura\Tests\Integration;

use furkankadioglu\eFatura\InvoiceManager;
use furkankadioglu\eFatura\Models\Country;
use furkankadioglu\eFatura\Models\CurrencyType;
use furkankadioglu\eFatura\Models\Invoice;
use furkankadioglu\eFatura\Models\InvoiceType;
use furkankadioglu\eFatura\Models\UnitType;
use PHPUnit\Framework\TestCase;

/**
 * GİB e-Arşiv test portalına (earsivportaltest.efatura.gov.tr) gerçek istek
 * atan testler. Varsayılan test çalıştırmasında yer almaz:
 *
 *     composer test-integration
 *
 * @group integration
 */
class PortalIntegrationTest extends TestCase
{
    /**
     * @var InvoiceManager
     */
    private static $client;

    public static function setUpBeforeClass(): void
    {
        self::$client = new InvoiceManager();
        self::$client->setDebugMode(true)->setTestCredentials()->connect();
    }

    private function makeInvoice()
    {
        $today = date("d/m/Y");

        $data = [
            "faturaTarihi" => $today,
            "saat" => date("H:i:s"),
            "paraBirimi" => CurrencyType::TURK_LIRASI,
            "dovzTLkur" => "0",
            "faturaTipi" => InvoiceType::SATIS,
            "vknTckn" => "11111111111",
            "aliciAdi" => "FURKAN",
            "aliciSoyadi" => "KADIOGLU",
            "vergiDairesi" => "MALTEPE",
            "ulke" => Country::TURKIYE,
            "bulvarcaddesokak" => "DENEME SK. DENEME MAH.",
            "sehir" => " ",
            "matrah" => 150,
            "malhizmetToplamTutari" => 150,
            "toplamIskonto" => "0",
            "hesaplanankdv" => 20,
            "vergilerToplami" => 20,
            "vergilerDahilToplamTutar" => 170,
            "odenecekTutar" => 170,
            "not" => "efatura entegrasyon testi",
            "malHizmetTable" => [
                [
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
                ],
                [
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
                ],
            ],
        ];

        $invoice = new Invoice();
        $invoice->mapWithTurkishKeys($data);

        return $invoice;
    }

    public function testTokenIsReceived()
    {
        $this->assertNotEmpty(self::$client->getToken());
    }

    public function testCreateDraftResolvesEttnFromPortal()
    {
        $invoice = $this->makeInvoice();
        $this->assertSame("", $invoice->getUuid());

        self::$client->createDraftBasicInvoice($invoice);

        $this->assertNotSame("", $invoice->getUuid());

        $apiInvoice = self::$client->getInvoiceFromAPI($invoice);
        $this->assertSame($invoice->getUuid(), $apiInvoice["faturaUuid"]);
        $this->assertSame($invoice->getDate(), $apiInvoice["faturaTarihi"]);

        $html = self::$client->getInvoiceHTML($invoice, false);
        $this->assertStringContainsString("Hesaplanan KDV(%10)", $html);
        $this->assertStringContainsString("Hesaplanan KDV(%20)", $html);

        $zip = self::$client->downloadInvoiceZip($invoice, false);
        $this->assertSame("PK", substr($zip, 0, 2));

        return $invoice;
    }

    public function testListInvoices()
    {
        $today = date("d/m/Y");
        $body = self::$client->getInvoicesFromAPI($today, $today);

        $this->assertIsArray($body);
        $this->assertIsArray(self::$client->getInvoices());
    }

    public function testListInvoicesIssuedToMe()
    {
        $today = date("d/m/Y");
        $body = self::$client->getInvoicesMeFromAPI($today, $today);

        $this->assertArrayHasKey("data", $body);
    }
}
