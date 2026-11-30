<?php

namespace furkankadioglu\eFatura;

use Exception;
use furkankadioglu\eFatura\Exceptions\ApiException;
use furkankadioglu\eFatura\Exceptions\NullDataException;
use furkankadioglu\eFatura\Exceptions\TestEnvironmentException;
use furkankadioglu\eFatura\Models\Invoice;
use furkankadioglu\eFatura\Models\UserInformations;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Ramsey\Uuid\Uuid;
use Mpdf\Mpdf;

class InvoiceManager
{
    /**
     * Api Urls
     */
    const BASE_URL = "https://earsivportal.efatura.gov.tr";
    const TEST_URL = "https://earsivportaltest.efatura.gov.tr";

    /**
     * Api Paths
     */
    const DISPATCH_PATH = "/earsiv-services/dispatch";
    const TOKEN_PATH = "/earsiv-services/assos-login";
    const REFERRER_PATH = "/intragiris.html";
    const ESIGN_PATH = "/earsiv-services/esign";
    const DOWNLOAD_PATH = "/earsiv-services/download";

    /**
     * Username field for auth
     *
     * @var string
     */
    protected $username;

    /**
     * Password field for auth
     *
     * @var string
     */
    protected $password;

    /**
     * Guzzle client variable
     *
     * @var \GuzzleHttp\ClientInterface
     */
    protected $client;

    /**
     * Session Token
     *
     * @var string
     */
    protected $token;

    /**
     * Language
     *
     * @var string
     */
    protected $language = "TR";

    /**
     * Current targeted invoice
     *
     * @var furkankadioglu\eFatura\Models\Invoice
     */
    protected $invoice;

    /**
     * Referrer variable
     *
     * @var string
     */
    protected $referrer;

    /**
     * Debug mode
     *
     * @var boolean
     */
    protected $debugMode = false;

    /**
     * Invoices
     *
     * @var array furkankadioglu\eFatura\Models\Invoice
     */
    protected $invoices = [];

    /**
     * User Informations
     *
     * @var furkankadioglu\eFatura\Models\UserInformations
     */
    protected $userInformations;


    /**
     * Operation identifier for SMS Verification
     *
     * @var string
     */
    protected $oid;

    /**
     * Base headers
     *
     * @var array
     */
    protected $headers = [
        "accept" => "*/*",
        "accept-language" => "tr,en-US;q=0.9,en;q=0.8",
        "cache-control" => "no-cache",
        "content-type" => "application/x-www-form-urlencoded;charset=UTF-8",
        "pragma" => "no-cache",
        "sec-fetch-mode" => "cors",
        "sec-fetch-site" => "same-origin",
        "User-Agent" => "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36", // Dummy UA
    ];

    /**
     * Default guzzle options
     *
     * @var array
     */
    protected $clientOptions = [
        "timeout" => 60,
        "connect_timeout" => 15,
    ];

    /**
     * Base construct method for guzzle and connection settings
     *
     * @param \GuzzleHttp\ClientInterface|null $client Özel bir Guzzle istemcisi (proxy, test vb. için)
     */
    public function __construct(?ClientInterface $client = null)
    {
        $this->referrer = $this->getBaseUrl() . self::REFERRER_PATH;
        $this->client = $client ?: new Client($this->clientOptions);
    }

    /**
     * Set a custom guzzle client (proxy, timeout, mock vb. için)
     *
     * @param \GuzzleHttp\ClientInterface $client
     * @return $this
     */
    public function setHttpClient(ClientInterface $client)
    {
        $this->client = $client;
        return $this;
    }

    /**
     * Get guzzle client
     *
     * @return \GuzzleHttp\ClientInterface
     */
    public function getHttpClient()
    {
        return $this->client;
    }

    /**
     * Request headers (Referer, seçili ortama göre belirlenir)
     *
     * @param array|null $headers
     * @return array
     */
    protected function getRequestHeaders($headers = null)
    {
        $this->referrer = $this->getBaseUrl() . self::REFERRER_PATH;

        return array_merge($this->headers, ["Referer" => $this->referrer], $headers ?: []);
    }

    /**
     * Setter function for username
     *
     * @param string $username
     * @return furkankadioglu\eFatura\InvoiceManager
     */
    public function setUsername($username)
    {
        $this->username = $username;
        return $this;
    }

    /**
     * Set a debug mode
     *
     * @param boolean $status
     * @return furkankadioglu\eFatura\InvoiceManager
     */
    public function setDebugMode($status)
    {
        $this->debugMode = (bool) $status;
        $this->referrer = $this->getBaseUrl() . self::REFERRER_PATH;
        return $this;
    }

    /**
     * Setter function for password
     *
     * @param string $password
     * @return furkankadioglu\eFatura\InvoiceManager
     */
    public function setPassword($password)
    {
        $this->password = $password;
        return $this;
    }

    /**
     * Get test credentials from GİB test portal (or set given ones)
     *
     * @param string|null $username
     * @param string|null $password
     * @return furkankadioglu\eFatura\InvoiceManager
     */
    public function setTestCredentials($username = null, $password = null)
    {
        if ($username && $password) {
            $this->username = $username;
            $this->password = $password;
            return $this;
        }

        $body = $this->sendRequestAndGetBody(self::ESIGN_PATH, [
            "assoscmd" => "kullaniciOner",
            "rtype" => "json",
        ]);

        $this->checkError($body);

        if (empty($body["userid"])) {
            throw new TestEnvironmentException("eArsiv test kullanıcısı alınamadı. Lütfen daha sonra deneyin.");
        }

        $this->username = $body["userid"];
        $this->password = "1";
        return $this;
    }

    /**
     * Setter function for all credentials
     *
     * @param string $username
     * @param string $password
     * @return furkankadioglu\eFatura\InvoiceManager
     */
    public function setCredentials($username, $password)
    {
        $this->username = $username;
        $this->password = $password;
        return $this;
    }

    /**
     * Setter function for token
     *
     * @param string $token
     * @return furkankadioglu\eFatura\InvoiceManager
     */
    public function setToken($token)
    {
        $this->token = $token;
        return $this;
    }

    /**
     * Getter function for token
     *
     * @return string|null
     */
    public function getToken()
    {
        return $this->token;
    }

    /**
     * Connect with credentials
     *
     * @return furkankadioglu\eFatura\InvoiceManager
     */
    public function connect()
    {
        $this->getTokenFromApi();
        return $this;
    }

    /**
     * Get all credentials as an array
     *
     * @return array
     */
    public function getCredentials()
    {
        return [
            $this->username,
            $this->password
        ];
    }

    /**
     * Get base url
     *
     * @return string
     */
    public function getBaseUrl()
    {
        if ($this->debugMode) {
            return self::TEST_URL;
        }
        return self::BASE_URL;
    }

    /**
     * Send request, json decode and return response
     *
     * @param string $url
     * @param array $parameters
     * @param array $headers
     * @return array
     */
    private function sendRequestAndGetBody($url, $parameters, $headers = null)
    {
        $response = $this->client->request("POST", $this->getBaseUrl() . $url, [
            "headers" => $this->getRequestHeaders($headers),
            "form_params" => $parameters
        ]);

        $raw = (string) $response->getBody();
        $body = json_decode($raw, true);

        if (!is_array($body)) {
            $preview = trim(preg_replace('/\s+/', ' ', strip_tags($raw)));
            throw new ApiException(
                "GİB sunucusundan beklenmeyen bir yanıt alındı (HTTP " . $response->getStatusCode() . "): " . mb_substr($preview, 0, 200),
                0,
                null,
                ["raw" => $raw]
            );
        }

        return $body;
    }

    /**
     * Send a dispatch command and return checked response
     *
     * @param string $cmd
     * @param string $pageName
     * @param array $data
     * @param array|null $headers
     * @return array
     */
    protected function dispatch($cmd, $pageName, $data = [], $headers = null)
    {
        $parameters = [
            "cmd" => $cmd,
            "callid" => Uuid::uuid1()->toString(),
            "pageName" => $pageName,
            "token" => $this->token,
            "jp" => json_encode(empty($data) ? new \stdClass() : $data),
        ];

        $body = $this->sendRequestAndGetBody(self::DISPATCH_PATH, $parameters, $headers);
        $this->checkError($body);

        return $body;
    }

    /**
     * Get auth token
     *
     * @return string
     */
    public function getTokenFromApi()
    {
        $parameters = [
            "assoscmd" => $this->debugMode ? "login" : "anologin",
            "rtype" => "json",
            "userid" => $this->username,
            "sifre" => $this->password,
            "sifre2" => $this->password,
            "parola" => "1"
        ];

        $body = $this->sendRequestAndGetBody(self::TOKEN_PATH, $parameters);
        $this->checkError($body);

        if (empty($body["token"])) {
            throw new ApiException("GİB oturumu açılamadı, token alınamadı. Kullanıcı adı ve şifrenizi kontrol edin.", 0, null, $body);
        }

        return $this->token = $body["token"];
    }

    /**
     * Logout from API
     *
     * @return string
     */
    public function logOutFromAPI()
    {
        $parameters = [
            "assoscmd" => "logout",
            "rtype" => "json",
            "token" => $this->token,
        ];

        $body = $this->sendRequestAndGetBody(self::TOKEN_PATH, $parameters);
        $this->checkError($body);
        $this->token = null;
        return true;
    }

    /**
     * Check error, if exist throw it!
     *
     * @param array $jsonData
     * @return void
     */
    private function checkError($jsonData)
    {
        if (!isset($jsonData["error"]) && empty($jsonData["data"]["hata"])) {
            return;
        }

        $messages = [];

        if (isset($jsonData["messages"]) && is_array($jsonData["messages"])) {
            foreach ($jsonData["messages"] as $message) {
                if (is_array($message) && !empty($message["text"])) {
                    $messages[] = $message["text"];
                } elseif (is_string($message) && $message !== "") {
                    $messages[] = $message;
                }
            }
        }

        if (isset($jsonData["error"]) && is_string($jsonData["error"]) && !is_numeric($jsonData["error"])) {
            $messages[] = $jsonData["error"];
        }

        if (!empty($jsonData["data"]["hata"]) && is_string($jsonData["data"]["hata"])) {
            $messages[] = $jsonData["data"]["hata"];
        }

        $text = "Sunucu taraflı bir hata oluştu!";
        if ($messages) {
            $text .= " " . implode(" ", array_unique($messages));
        }

        throw new ApiException($text, 0, null, $jsonData);
    }

    /**
     * Setter function for invoice
     *
     * @param Invoice $invoice
     * @return furkankadioglu\eFatura\InvoiceManager
     */
    public function setInvoice(Invoice $invoice)
    {
        $this->invoice = $invoice;
        return $this;
    }

    /**
     * Getter function for invoice
     *
     * @return furkankadioglu\eFatura\Models\Invoice
     */
    public function getInvoice()
    {
        return $this->invoice;
    }

    /**
     * Getter function for invoices
     *
     * @return array furkankadioglu\eFatura\Models\Invoice
     */
    public function getInvoices()
    {
        return $this->invoices;
    }

    /**
     * Get company name from tax number via api
     *
     * @param string $taxNr
     * @return array
     */
    public function getCompanyInfo($taxNr)
    {
        return $this->dispatch("SICIL_VEYA_MERNISTEN_BILGILERI_GETIR", "RG_BASITFATURA", ["vknTcknn" => (string) $taxNr]);
    }

    /**
     * Get invoices from api
     *
     * @param string $startDate
     * @param string $endDate
     * @return array
     */
    public function getInvoicesFromAPI($startDate, $endDate)
    {
        $body = $this->dispatch("EARSIV_PORTAL_TASLAKLARI_GETIR", "RG_BASITTASLAKLAR", [
            "baslangic" => $startDate,
            "bitis" => $endDate,
            "hangiTip" => "5000/30000",
            "table" => [],
        ]);

        // Array tipinden verilen tarih aralığında yer alan faturalar dönüyor (eskiden yeniye)
        $this->invoices = isset($body["data"]) && is_array($body["data"]) ? $body["data"] : [];

        return $body;
    }

    /**
     * Adımıza düzenlenen faturaları sorgulama
     *
     * @param string $startDate
     * @param string $endDate
     * @param string $hourlySearchInterval Portalın saatlik arama aralığı ("NONE" = tüm gün)
     * @return array
     */
    public function getInvoicesMeFromAPI($startDate, $endDate, $hourlySearchInterval = "NONE")
    {
        // hourlySearchInterval gönderilmezse portal NullPointerException dönüyor.
        $body = $this->dispatch("EARSIV_PORTAL_ADIMA_KESILEN_BELGELERI_GETIR", "RG_ALICI_TASLAKLAR", [
            "baslangic" => $startDate,
            "bitis" => $endDate,
            "hourlySearchInterval" => $hourlySearchInterval,
        ]);

        // Array tipinden verilen tarih aralığında yer alan faturalar dönüyor
        $this->invoices = isset($body["data"]) && is_array($body["data"]) ? $body["data"] : [];

        return $body;
    }

    /**
     * Get main three menu from api
     *
     * @return array
     */
    public function getMainTreeMenuFromAPI()
    {
        $body = $this->dispatch("getUserMenu", "MAINTREEMENU", ["ANONIM_LOGIN" => "1"]);

        return $body["data"];
    }

    /**
     * Use given invoice or the current one
     *
     * @param Invoice|null $invoice
     * @return Invoice
     */
    protected function resolveInvoice(?Invoice $invoice = null)
    {
        if ($invoice != null) {
            $this->invoice = $invoice;
        }

        if ($this->invoice == null) {
            throw new NullDataException("Invoice variable not exist");
        }

        return $this->invoice;
    }

    /**
     * Use given invoice or the current one, ETTN required
     *
     * @param Invoice|null $invoice
     * @return Invoice
     */
    protected function resolveInvoiceWithUuid(?Invoice $invoice = null)
    {
        $invoice = $this->resolveInvoice($invoice);

        if ($invoice->getUuid() === "" || $invoice->getUuid() === null) {
            throw new NullDataException("Faturanın ETTN (uuid) bilgisi yok. Taslağı createDraftBasicInvoice() ile oluşturun ya da setUuid() ile ETTN verin.");
        }

        return $invoice;
    }

    /**
     * Create draft basic invoice
     *
     * GİB, yeni taslaklarda istemcinin gönderdiği ETTN'yi artık kabul etmiyor
     * ("Ettn ya eksik ya boş ya da 36 uzunluk sınırına uymuyor."). Bu yüzden
     * yeni taslaklar ETTN'siz gönderilir, portalın ürettiği ETTN taslak
     * listesinden bulunup faturaya yazılır ($invoice->getUuid()).
     *
     * @param Invoice $invoice
     * @return furkankadioglu\eFatura\InvoiceManager
     */
    public function createDraftBasicInvoice(?Invoice $invoice = null)
    {
        $invoice = $this->resolveInvoice($invoice);

        $data = $invoice->export();
        $isNewDraft = empty($data["belgeNumarasi"]);
        $knownEttns = [];

        if ($isNewDraft) {
            unset($data["faturaUuid"]);
            list($startDate, $endDate) = $this->getDraftLookupRange($invoice->getDate());
            $knownEttns = array_column($this->fetchDrafts($startDate, $endDate), "ettn");
        }

        $body = $this->dispatch("EARSIV_PORTAL_FATURA_OLUSTUR", "RG_BASITFATURA", $data);

        if (!isset($body["data"]) || !is_string($body["data"]) || strpos($body["data"], "başarıyla") === false) {
            $message = isset($body["data"]) && is_string($body["data"]) ? $body["data"] : "Bilinmeyen hata";
            throw new ApiException("Fatura oluşturulamadı: " . $message, 0, null, $body);
        }

        if ($isNewDraft) {
            $ettn = $this->findCreatedDraftEttn($startDate, $endDate, $knownEttns, $invoice->getTaxOrIdentityNumber());
            if ($ettn) {
                $invoice->setUuid($ettn);
            }
        }

        return $this;
    }

    /**
     * Taslak listesini getirir (ham satırlar)
     *
     * @param string $startDate
     * @param string $endDate
     * @return array
     */
    protected function fetchDrafts($startDate, $endDate)
    {
        $body = $this->dispatch("EARSIV_PORTAL_TASLAKLARI_GETIR", "RG_BASITTASLAKLAR", [
            "baslangic" => $startDate,
            "bitis" => $endDate,
            "hangiTip" => "5000/30000",
            "table" => [],
        ]);

        return isset($body["data"]) && is_array($body["data"]) ? $body["data"] : [];
    }

    /**
     * Yeni oluşturulan taslağın ETTN'sini bulmak için tarih aralığı (d/m/Y)
     *
     * @param string $invoiceDate
     * @return array [başlangıç, bitiş]
     */
    protected function getDraftLookupRange($invoiceDate)
    {
        $today = new \DateTime("today");
        $date = \DateTime::createFromFormat("!d/m/Y", (string) $invoiceDate);

        if (!$date) {
            $date = $today;
        }

        $start = $date < $today ? $date : $today;
        $end = $date > $today ? $date : $today;

        return [$start->format("d/m/Y"), $end->format("d/m/Y")];
    }

    /**
     * Oluşturma öncesi listede olmayan yeni taslağın ETTN'sini bulur
     *
     * @param string $startDate
     * @param string $endDate
     * @param array $knownEttns
     * @param string $taxOrIdentityNumber
     * @return string|null
     */
    protected function findCreatedDraftEttn($startDate, $endDate, array $knownEttns, $taxOrIdentityNumber)
    {
        $newDrafts = array_values(array_filter($this->fetchDrafts($startDate, $endDate), function ($row) use ($knownEttns) {
            return !empty($row["ettn"]) && !in_array($row["ettn"], $knownEttns, true);
        }));

        $sameRecipient = array_values(array_filter($newDrafts, function ($row) use ($taxOrIdentityNumber) {
            return isset($row["aliciVknTckn"]) && (string) $row["aliciVknTckn"] === (string) $taxOrIdentityNumber;
        }));

        $candidates = $sameRecipient ?: $newDrafts;

        if (!$candidates) {
            return null;
        }

        // Portal taslakları eskiden yeniye sıralı döndürür.
        $last = end($candidates);
        return $last["ettn"];
    }

    /**
     * Get html invoice
     *
     * @param Invoice $invoice
     * @param boolean $signed
     * @return string
     */
    public function getInvoiceHTML(?Invoice $invoice = null, $signed = true)
    {
        $invoice = $this->resolveInvoiceWithUuid($invoice);

        $body = $this->dispatch("EARSIV_PORTAL_FATURA_GOSTER", "RG_TASLAKLAR", [
            "ettn" => $invoice->getUuid(),
            "onayDurumu" => $signed ? "Onaylandı" : "Onaylanmadı"
        ]);

        return $body["data"];
    }

    /**
     * PDF Export (mpdf/mpdf paketi gerekir: composer require mpdf/mpdf)
     *
     * Varsayılan olarak PDF'i tarayıcıya basar (eski davranış). Dosyaya
     * kaydetmek için $destination = "F" ve $fileName = "/yol/fatura.pdf",
     * içerik olarak almak için $destination = "S" kullanın.
     *
     * Not: PDF, portalın HTML çıktısından mPDF ile üretilir; görünüm portalın
     * kendi PDF'iyle birebir aynı olmayabilir. Resmi çıktı için
     * downloadInvoiceZip() kullanın.
     *
     * @param Invoice $invoice
     * @param boolean $signed
     * @param string $fileName
     * @param string $destination mPDF çıktı hedefi: I (tarayıcı), D (indir), F (dosya), S (string)
     * @return mixed
     */
    public function getInvoicePDF(?Invoice $invoice = null, $signed = true, $fileName = "", $destination = "")
    {
        if (!class_exists(Mpdf::class)) {
            throw new \RuntimeException("PDF çıktısı için mpdf/mpdf paketi gerekli: composer require mpdf/mpdf");
        }

        $data = $this->getInvoiceHTML($invoice, $signed);
        $mpdf = new Mpdf();
        $mpdf->WriteHTML($data);
        return $mpdf->Output($fileName, $destination);
    }

    /**
     * Cancel (delete) a draft invoice
     *
     * Yalnızca onaylanmamış taslakları siler. İmzalanmış bir fatura için
     * createCancellationRequest() ile iptal talebi oluşturun.
     *
     * @param Invoice $invoice
     * @param string $reason
     * @return boolean
     */
    public function cancelInvoice(?Invoice $invoice = null, $reason = "Yanlış İşlem")
    {
        $invoice = $this->resolveInvoiceWithUuid($invoice);

        $body = $this->dispatch("EARSIV_PORTAL_FATURA_SIL", "RG_TASLAKLAR", [
            "silinecekler" => [[
                "belgeTuru" => "FATURA",
                "ettn" => $invoice->getUuid(),
            ]],
            "aciklama" => $reason
        ]);

        if (!isset($body["data"]) || !is_string($body["data"]) || strpos($body["data"], "başarıyla") === false) {
            $message = isset($body["data"]) && is_string($body["data"]) ? $body["data"] : "Bilinmeyen hata";
            throw new ApiException("Fatura silinemedi: " . $message, 0, null, $body);
        }

        return true;
    }

    /**
     * İmzalanmış bir e-Arşiv fatura için iptal talebi oluşturur
     *
     * @param Invoice $invoice
     * @param string $explanation Talep açıklaması
     * @return string Portalın yanıt mesajı
     */
    public function createCancellationRequest(?Invoice $invoice = null, $explanation = "Yanlış İşlem")
    {
        $invoice = $this->resolveInvoiceWithUuid($invoice);

        $body = $this->dispatch("EARSIV_PORTAL_IPTAL_TALEBI_OLUSTUR", "RG_TASLAKLAR", [
            "ettn" => $invoice->getUuid(),
            "onayDurumu" => "Onaylandı",
            "belgeTuru" => "FATURA",
            "talepAciklama" => $explanation,
        ]);

        return $body["data"];
    }

    /**
     * Get an invoice from API
     *
     * @param Invoice $invoice
     * @return array
     */
    public function getInvoiceFromAPI(?Invoice $invoice = null)
    {
        $invoice = $this->resolveInvoiceWithUuid($invoice);

        $body = $this->dispatch("EARSIV_PORTAL_FATURA_GETIR", "RG_BASITFATURA", [
            "ettn" => $invoice->getUuid()
        ]);

        return $body["data"];
    }

    /**
     * Get download url
     *
     * Not: GİB indirme bağlantısını token'ı alan IP adresine bağlar. Bağlantı
     * başka bir makineden (ör. müşterinin tarayıcısından) açılırsa
     * "Oturum geçersiz (clientIP)" hatası alınır. Dosyayı sunucuda indirmek
     * için downloadInvoiceZip() / saveInvoiceZip() kullanın.
     *
     * @param Invoice $invoice
     * @param boolean $signed
     * @return string
     */
    public function getDownloadURL(?Invoice $invoice = null, $signed = true)
    {
        $invoice = $this->resolveInvoiceWithUuid($invoice);

        return $this->getBaseUrl() . self::DOWNLOAD_PATH . "?" . http_build_query([
            "token" => $this->token,
            "ettn" => $invoice->getUuid(),
            "belgeTip" => "FATURA",
            "onayDurumu" => $signed ? "Onaylandı" : "Onaylanmadı",
            "cmd" => "EARSIV_PORTAL_BELGE_INDIR",
        ]);
    }

    /**
     * Faturayı (XML + HTML içeren) zip olarak indirir ve içeriğini döndürür
     *
     * @param Invoice $invoice
     * @param boolean $signed
     * @return string zip içeriği
     */
    public function downloadInvoiceZip(?Invoice $invoice = null, $signed = true)
    {
        $response = $this->client->request("GET", $this->getDownloadURL($invoice, $signed), [
            "headers" => $this->getRequestHeaders(),
        ]);

        $content = (string) $response->getBody();

        if (substr($content, 0, 2) !== "PK") {
            $body = json_decode($content, true);
            if (is_array($body)) {
                $this->checkError($body);
            }
            $preview = trim(preg_replace('/\s+/', ' ', strip_tags($content)));
            throw new ApiException("Fatura indirilemedi: " . mb_substr($preview, 0, 200), 0, null, is_array($body) ? $body : ["raw" => $content]);
        }

        return $content;
    }

    /**
     * Faturayı zip olarak diske kaydeder
     *
     * @param string $path Kaydedilecek dosya yolu (ör. /tmp/fatura.zip) ya da klasör
     * @param Invoice $invoice
     * @param boolean $signed
     * @return string Kaydedilen dosyanın yolu
     */
    public function saveInvoiceZip($path, ?Invoice $invoice = null, $signed = true)
    {
        $content = $this->downloadInvoiceZip($invoice, $signed);

        if (is_dir($path)) {
            $path = rtrim($path, "/\\") . DIRECTORY_SEPARATOR . $this->invoice->getUuid() . ".zip";
        }

        if (file_put_contents($path, $content) === false) {
            throw new \RuntimeException("Dosya kaydedilemedi: " . $path);
        }

        return $path;
    }

    /**
     * Set invoice manager user informations
     *
     * @param furkankadioglu\eFatura\Models\UserInformations $userInformations
     * @return furkankadioglu\eFatura\InvoiceManager
     */
    public function setUserInformations(UserInformations $userInformations)
    {
        $this->userInformations = $userInformations;
        return $this;
    }

    /**
     * Get invoice manager user informations
     *
     * @return furkankadioglu\eFatura\Models\UserInformations
     */
    public function getUserInformations()
    {
        return $this->userInformations;
    }

    /**
     * Get user informations data
     *
     * @return furkankadioglu\eFatura\Models\UserInformations
     */
    public function getUserInformationsData()
    {
        $body = $this->dispatch("EARSIV_PORTAL_KULLANICI_BILGILERI_GETIR", "RG_KULLANICI");

        $userInformations = new UserInformations($body["data"]);
        return $this->userInformations = $userInformations;
    }

    /**
     * Get Invoices from API
     *
     * @param string $startDate
     * @param string $endDate
     * @param array $ettn
     * @return array
     */
    public function getEttnInvoiceFromAPIArray($startDate, $endDate, $ettn)
    {
        $this->getInvoicesFromAPI($startDate, $endDate);

        $dataFiltered = [];
        foreach ($this->invoices as $item) {
            if ($item["onayDurumu"] == "Onaylanmadı" && in_array($item["ettn"], (array) $ettn)) {
                $dataFiltered[] = $item;
            }
        }

        $this->invoices = $dataFiltered;
        return $dataFiltered;
    }

    /**
     * Send user informations data
     *
     * @param UserInformations $userInformations
     * @return array
     */
    public function sendUserInformationsData(?UserInformations $userInformations = null)
    {
        if ($userInformations != null) {
            $this->userInformations = $userInformations;
        }

        if ($this->userInformations == null) {
            throw new NullDataException("User informations data not exist");
        }

        $body = $this->dispatch("EARSIV_PORTAL_KULLANICI_BILGILERI_KAYDET", "RG_KULLANICI", $this->userInformations->export());

        return $body["data"];
    }

    /**
     * Portalda kayıtlı cep telefonu numarası
     *
     * @return string
     */
    public function getPhoneNumberFromAPI()
    {
        $body = $this->dispatch("EARSIV_PORTAL_TELEFONNO_SORGULA", "RG_BASITTASLAKLAR");

        if (empty($body["data"]["telefon"])) {
            throw new ApiException("e-Arşiv portalında kayıtlı bir cep telefonu numarası bulunamadı. Numarayı portaldaki kullanıcı bilgilerinden tanımlayın.", 0, null, $body);
        }

        return $body["data"]["telefon"];
    }

    /**
     * Send SMS verification code
     *
     * Not: GİB test ortamı SMS onayını desteklemez ("Bu işlem için yetkiniz yok").
     *
     * @param string $phoneNumber Kullanılmıyor; GİB yalnızca portalda kayıtlı numaraya SMS gönderir.
     * @return string Operation id
     */
    public function sendSMSVerification($phoneNumber = null)
    {
        $phoneNumber = $this->getPhoneNumberFromAPI();

        $body = $this->dispatch("EARSIV_PORTAL_SMSSIFRE_GONDER", "RG_SMSONAY", [
            "CEPTEL" => $phoneNumber,
            "KCEPTEL" => false,
            "TIP" => ""
        ]);

        if (empty($body["data"]["oid"])) {
            throw new ApiException("SMS gönderilemedi, operasyon numarası (oid) alınamadı.", 0, null, $body);
        }

        $this->oid = $body["data"]["oid"];

        return $this->oid;
    }

    /**
     * Verify SMS code and sign invoices
     *
     * İmzalanacak faturalar $invoices ile verilebilir: Invoice nesneleri, ETTN
     * dizgeleri ya da getInvoicesFromAPI()/getEttnInvoiceFromAPIArray()
     * satırları. Verilmezse en son listelenen faturalardan onaylanmamış
     * olanlar kullanılır (eski davranış). Birden fazla fatura tek SMS ile
     * imzalanabilir.
     *
     * @param string $code SMS ile gelen kod
     * @param string|null $operationId sendSMSVerification() dönüşü
     * @param array|Invoice|string|null $invoices
     * @return boolean
     */
    public function verifySMSCode($code, $operationId = null, $invoices = null)
    {
        $operationId = $operationId ?: $this->oid;

        if (!$operationId) {
            throw new NullDataException("SMS operasyon numarası (oid) yok. Önce sendSMSVerification() çağırın.");
        }

        $documents = $this->normalizeDocumentsToSign($invoices === null ? $this->invoices : $invoices);

        if (!$documents) {
            throw new NullDataException("İmzalanacak (onaylanmamış) fatura bulunamadı.");
        }

        $body = $this->dispatch("0lhozfib5410mp", "RG_SMSONAY", [
            "DATA" => array_map(function ($document) {
                return ["belgeTuru" => $document["belgeTuru"], "ettn" => $document["ettn"]];
            }, $documents),
            "SIFRE" => (string) $code,
            "OID" => $operationId,
            "OPR" => 1,
        ]);

        if (isset($body["data"]["sonuc"]) && (string) $body["data"]["sonuc"] === "1") {
            return true;
        }

        // GİB bazı durumlarda imza başarılı olduğu halde "sonuc" alanını boş
        // döndürüyor. Bu durumda faturaların onay durumuna bakılır.
        if (!isset($body["data"]["sonuc"]) || (string) $body["data"]["sonuc"] === "") {
            return $this->areDocumentsSigned($documents);
        }

        return false;
    }

    /**
     * İmzalanacak belgeleri [ettn, belgeTuru, tarih] biçimine getirir
     *
     * @param mixed $invoices
     * @return array
     */
    protected function normalizeDocumentsToSign($invoices)
    {
        if ($invoices instanceof Invoice || is_string($invoices)) {
            $invoices = [$invoices];
        }

        $documents = [];

        foreach ((array) $invoices as $item) {
            if ($item instanceof Invoice) {
                $document = ["ettn" => $item->getUuid(), "belgeTuru" => "FATURA", "tarih" => $item->getDate()];
            } elseif (is_string($item)) {
                $document = ["ettn" => $item, "belgeTuru" => "FATURA", "tarih" => null];
            } elseif (is_array($item) && !empty($item["ettn"])) {
                // Silinmiş ya da zaten onaylanmış faturalar imzaya gönderilmez.
                if (isset($item["onayDurumu"]) && $item["onayDurumu"] !== "Onaylanmadı") {
                    continue;
                }
                $document = [
                    "ettn" => $item["ettn"],
                    "belgeTuru" => !empty($item["belgeTuru"]) ? $item["belgeTuru"] : "FATURA",
                    "tarih" => isset($item["belgeTarihi"]) ? str_replace("-", "/", $item["belgeTarihi"]) : null,
                ];
            } else {
                continue;
            }

            if ($document["ettn"]) {
                $documents[$document["ettn"]] = $document;
            }
        }

        return array_values($documents);
    }

    /**
     * Belgelerin hepsi "Onaylandı" durumunda mı?
     *
     * @param array $documents
     * @return boolean
     */
    protected function areDocumentsSigned(array $documents)
    {
        $dates = [];
        foreach ($documents as $document) {
            $date = $document["tarih"] ? \DateTime::createFromFormat("!d/m/Y", $document["tarih"]) : false;
            if (!$date) {
                return false;
            }
            $dates[] = $date;
        }

        $today = new \DateTime("today");
        $start = min($dates);
        $end = max(array_merge($dates, [$today]));

        $status = [];
        foreach ($this->fetchDrafts($start->format("d/m/Y"), $end->format("d/m/Y")) as $row) {
            if (isset($row["ettn"], $row["onayDurumu"])) {
                $status[$row["ettn"]] = $row["onayDurumu"];
            }
        }

        foreach ($documents as $document) {
            if (!isset($status[$document["ettn"]]) || $status[$document["ettn"]] !== "Onaylandı") {
                return false;
            }
        }

        return true;
    }
}
