<?php

namespace furkankadioglu\eFatura\Tests;

use furkankadioglu\eFatura\Exceptions\ApiException;
use furkankadioglu\eFatura\Exceptions\NullDataException;
use furkankadioglu\eFatura\InvoiceManager;
use furkankadioglu\eFatura\Models\Invoice;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

/**
 * Ağ bağlantısı gerektirmeyen testler. İstekler Guzzle MockHandler ile
 * yakalanır, gönderilen parametreler doğrulanır.
 */
class InvoiceManagerTest extends TestCase
{
    /**
     * @var array
     */
    private $history = [];

    /**
     * @param array $responses
     * @return InvoiceManager
     */
    private function managerWithResponses(array $responses)
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler(array_map(function ($response) {
            if ($response instanceof Response) {
                return $response;
            }
            return new Response(200, ["Content-Type" => "application/json"], json_encode($response));
        }, $responses)));
        $stack->push(Middleware::history($this->history));

        $manager = new InvoiceManager(new Client(["handler" => $stack]));
        $manager->setToken("TOKEN");

        return $manager;
    }

    /**
     * @param int $index
     * @return array form parametreleri
     */
    private function sentParams($index)
    {
        parse_str((string) $this->history[$index]["request"]->getBody(), $params);
        return $params;
    }

    /**
     * @param int $index
     * @return array çözümlenmiş jp alanı
     */
    private function sentPayload($index)
    {
        return json_decode($this->sentParams($index)["jp"], true);
    }

    private function draftRow($ettn, $status = "Onaylanmadı", $vkn = "11111111111", $date = null)
    {
        return [
            "belgeNumarasi" => "GIB" . substr(md5($ettn), 0, 8),
            "aliciVknTckn" => $vkn,
            "aliciUnvanAdSoyad" => "TEST",
            "belgeTarihi" => $date ?: date("d-m-Y"),
            "belgeTuru" => "FATURA",
            "onayDurumu" => $status,
            "ettn" => $ettn,
        ];
    }

    public function testCredentials()
    {
        $client = new InvoiceManager();
        $client->setUsername("yyy");
        $this->assertEquals(["yyy", null], $client->getCredentials());

        $client->setPassword("xxx");
        $this->assertEquals(["yyy", "xxx"], $client->getCredentials());

        $client->setCredentials("aaa", "bbb");
        $this->assertEquals(["aaa", "bbb"], $client->getCredentials());
    }

    public function testUrls()
    {
        $client = new InvoiceManager();
        $client->setDebugMode(true);
        $this->assertEquals("https://earsivportaltest.efatura.gov.tr", $client->getBaseUrl());

        $client->setDebugMode(false);
        $this->assertEquals("https://earsivportal.efatura.gov.tr", $client->getBaseUrl());
    }

    public function testSetTokenIsChainable()
    {
        $client = new InvoiceManager();
        $this->assertSame($client, $client->setToken("abc"));
        $this->assertSame("abc", $client->getToken());
    }

    public function testRefererFollowsDebugMode()
    {
        $manager = $this->managerWithResponses([["data" => []]]);
        $manager->setDebugMode(true)->getMainTreeMenuFromAPI();

        $request = $this->history[0]["request"];
        $this->assertSame("https://earsivportaltest.efatura.gov.tr/intragiris.html", $request->getHeaderLine("Referer"));
        $this->assertSame("earsivportaltest.efatura.gov.tr", $request->getUri()->getHost());
    }

    public function testConnectStoresToken()
    {
        $manager = $this->managerWithResponses([["token" => "NEWTOKEN"]]);
        $manager->setCredentials("user", "pass")->connect();

        $this->assertSame("NEWTOKEN", $manager->getToken());
        $params = $this->sentParams(0);
        $this->assertSame("anologin", $params["assoscmd"]);
        $this->assertSame("user", $params["userid"]);
    }

    public function testConnectWithoutTokenThrows()
    {
        $manager = $this->managerWithResponses([["foo" => "bar"]]);

        $this->expectException(ApiException::class);
        $manager->setCredentials("user", "pass")->connect();
    }

    public function testPortalErrorMessageIsIncludedInException()
    {
        $manager = $this->managerWithResponses([[
            "error" => "1",
            "messages" => [["type" => "4", "text" => "Oturum zamanaşımına uğradı, yeni oturum açınız."]],
        ]]);

        try {
            $manager->getMainTreeMenuFromAPI();
            $this->fail("ApiException bekleniyordu");
        } catch (ApiException $e) {
            $this->assertStringContainsString("Oturum zamanaşımına uğradı", $e->getMessage());
            $this->assertSame("1", $e->getResponseData()["error"]);
        }
    }

    public function testNonJsonResponseThrows()
    {
        $manager = $this->managerWithResponses([new Response(200, [], "<html><body>Request Rejected</body></html>")]);

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage("Request Rejected");
        $manager->getMainTreeMenuFromAPI();
    }

    public function testCreateDraftDoesNotSendEttnAndResolvesItFromPortal()
    {
        $existing = $this->draftRow("c3f737d9-81ef-4587-8fa2-8a9335f98cac");
        $other = $this->draftRow("4c7d05d7-62d3-436e-b347-52da868a6073", "Onaylanmadı", "2222222222");
        $created = $this->draftRow("8751082c-d07f-4915-a268-03d859d5d6ca");

        $manager = $this->managerWithResponses([
            ["data" => [$existing]],
            ["data" => "Faturanız başarıyla oluşturulmuştur. Düzenlenen Belgeler menüsünden faturanıza ulaşabilirsiniz."],
            ["data" => [$existing, $created, $other]],
        ]);

        $invoice = new Invoice(["date" => date("d/m/Y"), "taxOrIdentityNumber" => "11111111111"]);
        $manager->createDraftBasicInvoice($invoice);

        $this->assertSame("EARSIV_PORTAL_FATURA_OLUSTUR", $this->sentParams(1)["cmd"]);
        $this->assertArrayNotHasKey("faturaUuid", $this->sentPayload(1));
        $this->assertSame($created["ettn"], $invoice->getUuid());
        $this->assertSame($invoice, $manager->getInvoice());
    }

    public function testCreateDraftFailureThrowsInsteadOfDying()
    {
        $manager = $this->managerWithResponses([
            ["data" => []],
            ["data" => "Teknik bir hata oluştu. Hata kodu: 1-599"],
        ]);

        try {
            $manager->createDraftBasicInvoice(new Invoice(["date" => date("d/m/Y")]));
            $this->fail("ApiException bekleniyordu");
        } catch (ApiException $e) {
            $this->assertStringContainsString("1-599", $e->getMessage());
        }
    }

    public function testExistingDraftKeepsEttn()
    {
        $uuid = "8751082c-d07f-4915-a268-03d859d5d6ca";
        $manager = $this->managerWithResponses([
            ["data" => "Faturanız başarıyla güncellenmiştir."],
        ]);

        $invoice = new Invoice(["uuid" => $uuid, "documentNumber" => "GIB2026000000001"]);
        $manager->createDraftBasicInvoice($invoice);

        $this->assertCount(1, $this->history);
        $this->assertSame($uuid, $this->sentPayload(0)["faturaUuid"]);
        $this->assertSame($uuid, $invoice->getUuid());
    }

    public function testMethodsRequiringEttnThrowWithoutIt()
    {
        $manager = $this->managerWithResponses([]);

        $this->expectException(NullDataException::class);
        $manager->getInvoiceHTML(new Invoice());
    }

    public function testDownloadUrlIsEncoded()
    {
        $manager = $this->managerWithResponses([]);
        $invoice = (new Invoice())->setUuid("8751082c-d07f-4915-a268-03d859d5d6ca");

        $url = $manager->getDownloadURL($invoice, true);

        $this->assertStringStartsWith("https://earsivportal.efatura.gov.tr/earsiv-services/download?", $url);
        $this->assertStringContainsString("onayDurumu=Onayland%C4%B1", $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame("Onaylandı", $query["onayDurumu"]);
        $this->assertSame("TOKEN", $query["token"]);
        $this->assertSame("8751082c-d07f-4915-a268-03d859d5d6ca", $query["ettn"]);
    }

    public function testDownloadInvoiceZip()
    {
        $manager = $this->managerWithResponses([
            new Response(200, ["Content-Type" => "application/zip"], "PK\x03\x04zipdata"),
            new Response(200, [], json_encode(["error" => "1", "messages" => [["text" => "Oturum geçersiz (clientIP)"]]])),
        ]);
        $invoice = (new Invoice())->setUuid("8751082c-d07f-4915-a268-03d859d5d6ca");

        $this->assertSame("PK\x03\x04zipdata", $manager->downloadInvoiceZip($invoice));
        $this->assertSame("GET", $this->history[0]["request"]->getMethod());

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage("clientIP");
        $manager->downloadInvoiceZip($invoice);
    }

    public function testCancelInvoiceSendsEttn()
    {
        $manager = $this->managerWithResponses([["data" => "1 fatura başarıyla silindi."]]);
        $invoice = (new Invoice())->setUuid("8751082c-d07f-4915-a268-03d859d5d6ca");

        $this->assertTrue($manager->cancelInvoice($invoice, "Hatalı"));
        $this->assertSame([
            "silinecekler" => [["belgeTuru" => "FATURA", "ettn" => "8751082c-d07f-4915-a268-03d859d5d6ca"]],
            "aciklama" => "Hatalı",
        ], $this->sentPayload(0));
    }

    public function testInvoicesIssuedToMeSendsHourlySearchInterval()
    {
        $manager = $this->managerWithResponses([["data" => []]]);
        $manager->getInvoicesMeFromAPI("01/11/2026", "30/11/2026");

        $this->assertSame([
            "baslangic" => "01/11/2026",
            "bitis" => "30/11/2026",
            "hourlySearchInterval" => "NONE",
        ], $this->sentPayload(0));
    }

    public function testSmsVerificationFlow()
    {
        $unsigned = $this->draftRow("8751082c-d07f-4915-a268-03d859d5d6ca");
        $deleted = $this->draftRow("c3f737d9-81ef-4587-8fa2-8a9335f98cac", "Silinmiş");

        $manager = $this->managerWithResponses([
            ["data" => [$unsigned, $deleted]],
            ["data" => ["telefon" => "5550000000"]],
            ["data" => ["oid" => "OID123"]],
            ["data" => ["sonuc" => "1"]],
        ]);

        $manager->getInvoicesFromAPI(date("d/m/Y"), date("d/m/Y"));
        $this->assertSame("OID123", $manager->sendSMSVerification());
        $this->assertSame("5550000000", $this->sentPayload(2)["CEPTEL"]);

        $this->assertTrue($manager->verifySMSCode("123456", "OID123"));

        $payload = $this->sentPayload(3);
        $this->assertSame("0lhozfib5410mp", $this->sentParams(3)["cmd"]);
        $this->assertSame([["belgeTuru" => "FATURA", "ettn" => $unsigned["ettn"]]], $payload["DATA"]);
        $this->assertSame("123456", $payload["SIFRE"]);
        $this->assertSame("OID123", $payload["OID"]);
    }

    public function testSmsVerificationWithMultipleInvoices()
    {
        $manager = $this->managerWithResponses([["data" => ["sonuc" => "1"]]]);

        $first = (new Invoice())->setUuid("8751082c-d07f-4915-a268-03d859d5d6ca");
        $this->assertTrue($manager->verifySMSCode("123456", "OID", [$first, "c3f737d9-81ef-4587-8fa2-8a9335f98cac"]));

        $this->assertSame([
            ["belgeTuru" => "FATURA", "ettn" => "8751082c-d07f-4915-a268-03d859d5d6ca"],
            ["belgeTuru" => "FATURA", "ettn" => "c3f737d9-81ef-4587-8fa2-8a9335f98cac"],
        ], $this->sentPayload(0)["DATA"]);
    }

    public function testSmsVerificationWithEmptyResultChecksInvoiceStatus()
    {
        $ettn = "8751082c-d07f-4915-a268-03d859d5d6ca";
        $manager = $this->managerWithResponses([
            ["data" => ["sonuc" => ""]],
            ["data" => [$this->draftRow($ettn, "Onaylandı")]],
            ["data" => ["sonuc" => ""]],
            ["data" => [$this->draftRow($ettn, "Onaylanmadı")]],
        ]);

        $rows = [$this->draftRow($ettn)];
        $this->assertTrue($manager->verifySMSCode("123456", "OID", $rows));
        $this->assertFalse($manager->verifySMSCode("123456", "OID", $rows));
    }

    public function testSmsVerificationFailureReturnsFalse()
    {
        $manager = $this->managerWithResponses([["data" => ["sonuc" => "0"]]]);

        $this->assertFalse($manager->verifySMSCode("000000", "OID", ["8751082c-d07f-4915-a268-03d859d5d6ca"]));
    }

    public function testSmsVerificationWithoutInvoicesThrows()
    {
        $manager = $this->managerWithResponses([]);

        $this->expectException(NullDataException::class);
        $manager->verifySMSCode("123456", "OID", []);
    }
}
