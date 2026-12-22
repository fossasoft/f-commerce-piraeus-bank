<?php
namespace Fcommerce\System\Library\Extension\PiraeusBank;
/**
 * Class PiraeusClient
 *
 * Talks to ePay Paycenter of Piraeus Bank (redirection method). It knows nothing about the shop.
 *
 * A payment starts with a ticket: a secret that only the bank and the shop know. The customer pays on the page of the bank,
 * and the answer that comes back is signed with the ticket.
 *
 * @package Fcommerce\System\Library\Extension\PiraeusBank
 */
class PiraeusClient {
	// The bank uses the same addresses for test and live. The credentials decide which it is.
	public const URL = 'https://paycenter.piraeusbank.gr';

	/**
	 * What the bank signs, in this order
	 */
	private const SIGNED = ['PosId', 'AcquirerId', 'MerchantReference', 'ApprovalCode', 'Parameters', 'ResponseCode', 'SupportReferenceID', 'AuthStatus', 'PackageNo', 'StatusFlag'];

	/**
	 * Number of each country (ISO 3166-1), for the 3-D Secure fields
	 */
	private const COUNTRIES = 'AD020 AE784 AF004 AG028 AI660 AL008 AM051 AO024 AQ010 AR032 AS016 AT040 AU036 AW533 AX248 AZ031 BA070 BB052 BD050 BE056 BF854 BG100 BH048 BI108 BJ204 BL652 BM060 BN096 BO068 BQ535 BR076 BS044 BT064 BV074 BW072 BY112 BZ084 CA124 CC166 CD180 CF140 CG178 CH756 CI384 CK184 CL152 CM120 CN156 CO170 CR188 CU192 CV132 CW531 CX162 CY196 CZ203 DE276 DJ262 DK208 DM212 DO214 DZ012 EC218 EE233 EG818 EH732 ER232 ES724 ET231 FI246 FJ242 FK238 FM583 FO234 FR250 GA266 GB826 GD308 GE268 GF254 GG831 GH288 GI292 GL304 GM270 GN324 GP312 GQ226 GR300 GS239 GT320 GU316 GW624 GY328 HK344 HM334 HN340 HR191 HT332 HU348 ID360 IE372 IL376 IM833 IN356 IO086 IQ368 IR364 IS352 IT380 JE832 JM388 JO400 JP392 KE404 KG417 KH116 KI296 KM174 KN659 KP408 KR410 KW414 KY136 KZ398 LA418 LB422 LC662 LI438 LK144 LR430 LS426 LT440 LU442 LV428 LY434 MA504 MC492 MD498 ME499 MF663 MG450 MH584 MK807 ML466 MM104 MN496 MO446 MP580 MQ474 MR478 MS500 MT470 MU480 MV462 MW454 MX484 MY458 MZ508 NA516 NC540 NE562 NF574 NG566 NI558 NL528 NO578 NP524 NR520 NU570 NZ554 OM512 PA591 PE604 PF258 PG598 PH608 PK586 PL616 PM666 PN612 PR630 PS275 PT620 PW585 PY600 QA634 RE638 RO642 RS688 RU643 RW646 SA682 SB090 SC690 SD729 SE752 SG702 SH654 SI705 SJ744 SK703 SL694 SM674 SN686 SO706 SR740 SS728 ST678 SV222 SX534 SY760 SZ748 TC796 TD148 TF260 TG768 TH764 TJ762 TK772 TL626 TM795 TN788 TO776 TR792 TT780 TV798 TW158 TZ834 UA804 UG800 UM581 US840 UY858 UZ860 VA336 VC670 VE862 VG092 VI850 VN704 VU548 WF876 WS882 YE887 YT175 ZA710 ZM894 ZW716';

	/**
	 * Constructor
	 *
	 * @param array<string, string> $credentials acquirer_id, merchant_id, pos_id, username, password
	 * @param string                $url
	 */
	public function __construct(#[\SensitiveParameter] private array $credentials, private string $url = self::URL) {
		foreach (['acquirer_id', 'merchant_id', 'pos_id', 'username', 'password'] as $key) {
			if (($this->credentials[$key] ?? '') === '') {
				throw new \InvalidArgumentException($key);
			}
		}
	}

	/**
	 * @return string
	 */
	public function getAcquirerId(): string {
		return $this->credentials['acquirer_id'];
	}

	/**
	 * @return string
	 */
	public function getPosId(): string {
		return $this->credentials['pos_id'];
	}

	/**
	 * Ask for a ticket
	 *
	 * @param string                $reference    new for each try, up to 50 characters
	 * @param string                $amount       in euro, such as 12.50
	 * @param int                   $installments
	 * @param array<string, string> $customer     fields of 3-D Secure, see customer()
	 *
	 * @throws \RuntimeException
	 *
	 * @return string the ticket
	 */
	public function getTicket(string $reference, string $amount, int $installments = 1, array $customer = []): string {
		$body = '';

		// The bank reads the fields in this order
		$fields = [
			'Username'          => $this->credentials['username'],
			'Password'          => md5($this->credentials['password']),
			'MerchantId'        => $this->credentials['merchant_id'],
			'PosId'             => $this->credentials['pos_id'],
			'AcquirerId'        => $this->credentials['acquirer_id'],
			'MerchantReference' => $reference,
			'RequestType'       => '02', // A sale. 00 would only hold the amount.
			'ExpirePreauth'     => '0',
			'Amount'            => $amount,
			'Installments'      => (string)($installments > 1 ? $installments : 0),
			'CurrencyCode'      => '978', // Euro
			'Bnpl'              => '0',
			'Parameters'        => $reference
		] + $customer;

		foreach ($fields as $name => $value) {
			$body .= '<' . $name . '>' . $this->escape($value) . '</' . $name . '>';
		}

		$answer = $this->call('/services/tickets/issuer.asmx', 'http://piraeusbank.gr/paycenter/redirection/IssueNewTicket', '<IssueNewTicket xmlns="http://piraeusbank.gr/paycenter/redirection"><Request>' . $body . '</Request></IssueNewTicket>');

		$code = $this->find($answer, 'IssueNewTicketResult', 'ResultCode');
		$ticket = $this->find($answer, 'IssueNewTicketResult', 'TranTicket');

		if ($code !== '0' || $ticket === '') {
			throw new \RuntimeException(trim('The bank gave no ticket. ' . $this->find($answer, 'IssueNewTicketResult', 'ResultDescription') . ' (' . $code . ')'));
		}

		return $ticket;
	}

	/**
	 * The form that takes the customer to the page of the bank
	 *
	 * @param string $reference
	 * @param string $language  el or en
	 *
	 * @return array{action: string, fields: array<string, string>}
	 */
	public function getForm(string $reference, string $language): array {
		return [
			'action' => $this->url . '/redirection/pay.aspx',
			'fields' => [
				'AcquirerId'        => $this->credentials['acquirer_id'],
				'MerchantId'        => $this->credentials['merchant_id'],
				'PosId'             => $this->credentials['pos_id'],
				'User'              => $this->credentials['username'],
				'LanguageCode'      => $language == 'el' ? 'el-GR' : 'en-US',
				'MerchantReference' => $reference,
				'ParamBackLink'     => ''
			]
		];
	}

	/**
	 * Is an answer really from the bank?
	 *
	 * @param array<string, string> $post
	 * @param string                $ticket
	 * @param string                $pos_id      as it was when the ticket was made
	 * @param string                $acquirer_id
	 *
	 * @return bool
	 */
	public static function verify(array $post, #[\SensitiveParameter] string $ticket, string $pos_id, string $acquirer_id): bool {
		if ($ticket === '') {
			return false;
		}

		$post = ['PosId' => $pos_id, 'AcquirerId' => $acquirer_id] + $post;

		$text = $ticket;

		foreach (self::SIGNED as $name) {
			$text .= ';' . ($post[$name] ?? '');
		}

		return hash_equals(strtoupper(hash_hmac('sha256', $text, $ticket)), strtoupper($post['HashKey'] ?? ''));
	}

	/**
	 * Was the payment approved? Only after verify().
	 *
	 * @param array<string, string> $post
	 *
	 * @return bool
	 */
	public static function isApproved(array $post): bool {
		return ($post['ResultCode'] ?? '') === '0' && strtolower($post['StatusFlag'] ?? '') === 'success' && in_array($post['ResponseCode'] ?? '', ['00', '08', '10', '16'], true);
	}

	/**
	 * Ask what happened to a payment whose answer did not arrive
	 *
	 * @param string $reference
	 *
	 * @throws \RuntimeException when there is no clear answer
	 *
	 * @return array{paid: bool, transaction_id: string, approval_code: string, text: string}
	 */
	public function followUp(string $reference): array {
		$acquirer_id = $this->credentials['acquirer_id'];

		// This service writes 14 as GR014
		if (ctype_digit($acquirer_id)) {
			$acquirer_id = 'GR' . str_pad($acquirer_id, 3, '0', STR_PAD_LEFT);
		}

		$answer = $this->call('/services/paymentgateway.asmx', 'http://piraeusbank.gr/paycenter/ProcessTransaction', '<ProcessTransaction xmlns="http://piraeusbank.gr/paycenter"><TransactionRequest xmlns="http://piraeusbank.gr/paycenter/1.0"><Header><RequestType>FOLLOW_UP</RequestType><RequestMethod>SYNCHRONOUS</RequestMethod><MerchantInfo><AcquirerID>' . $this->escape($acquirer_id) . '</AcquirerID><MerchantID>' . $this->escape($this->credentials['merchant_id']) . '</MerchantID><PosID>' . $this->escape($this->credentials['pos_id']) . '</PosID><ChannelType>3DSecure</ChannelType><User>' . $this->escape($this->credentials['username']) . '</User><Password>' . md5($this->credentials['password']) . '</Password></MerchantInfo></Header><Body><TransactionInfo><MerchantReference>' . $this->escape($reference) . '</MerchantReference></TransactionInfo></Body></TransactionRequest></ProcessTransaction>');

		$code = $this->find($answer, 'Header', 'ResultCode');
		$text = $this->find($answer, 'Header', 'ResultDescription');
		$status = strtolower($this->find($answer, 'TransactionInfo', 'StatusFlag'));

		$result = [
			'paid'           => false,
			'transaction_id' => $this->find($answer, 'TransactionInfo', 'TransactionID'),
			'approval_code'  => $this->find($answer, 'TransactionInfo', 'ApprovalCode'),
			'text'           => $this->find($answer, 'TransactionInfo', 'ResponseDescription') ?: $text
		];

		if ($this->find($answer, 'TransactionInfo', 'MerchantReference') !== $reference) {
			throw new \RuntimeException(trim('The bank did not answer about this payment. ' . $text . ' (' . $code . ')'));
		}

		// No payment with this reference
		if ($code === '1010') {
			return $result;
		}

		if ($code !== '0' || $status === '') {
			throw new \RuntimeException(trim($text . ' (' . $code . ')'));
		}

		if ($status === 'success') {
			if ($result['transaction_id'] === '' || $result['approval_code'] === '') {
				throw new \RuntimeException('The bank sent half an answer.');
			}

			$result['paid'] = true;
		}

		return $result;
	}

	/**
	 * What the bank of the card wants to know about the customer. With these, 3-D Secure asks fewer questions.
	 *
	 * @param array<string, string> $data name, email, telephone, and payment_ and shipping_ address_1, address_2, city, postcode, iso_code_2
	 *
	 * @return array<string, string>
	 */
	public static function customer(array $data): array {
		$text = static fn (string $value, int $length = 50): string => trim(mb_substr((string)preg_replace(['~[^\p{L}\p{N} /:_().,+\-]~u', '/\s+/'], ['', ' '], $value), 0, $length));

		$fields = [];

		// Same order as in the manual
		foreach (['payment' => 'Bill', 'shipping' => 'Ship'] as $type => $name) {
			$country = self::country($data[$type . '_iso_code_2'] ?? '');

			if ($country === '' || ($data[$type . '_address_1'] ?? '') === '') {
				continue;
			}

			$fields += [
				$name . 'AddrCity'     => $text($data[$type . '_city'] ?? ''),
				$name . 'AddrCountry'  => $country,
				$name . 'AddrLine1'    => $text($data[$type . '_address_1']),
				$name . 'AddrLine2'    => $text($data[$type . '_address_2'] ?? ''),
				$name . 'AddrPostCode' => (string)preg_replace('/[^A-Za-z0-9 \-]/', '', substr($data[$type . '_postcode'] ?? '', 0, 16))
			];
		}

		$fields['CardholderName'] = $text($data['name'] ?? '', 45);
		$fields['Email'] = filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL) ? $data['email'] : '';

		// Only Greek numbers are clear enough to send: country, a dash and the number
		$phone = (string)preg_replace(['/\D/', '/^(00)?30(?=[26]\d{9}$)/'], '', $data['telephone'] ?? '');

		if (preg_match('/^[26]\d{9}$/', $phone)) {
			$fields[$phone[0] == '6' ? 'MobilePhone' : 'HomePhone'] = '30-' . $phone;
		}

		return array_filter($fields, static fn (string $value): bool => $value !== '');
	}

	/**
	 * @param string $iso_code_2
	 *
	 * @return string
	 */
	private static function country(string $iso_code_2): string {
		return preg_match('/^[A-Z]{2}$/D', $iso_code_2) && preg_match('/\b' . $iso_code_2 . '(\d{3})\b/', self::COUNTRIES, $match) ? $match[1] : '';
	}

	/**
	 * @param string $path
	 * @param string $action
	 * @param string $body
	 *
	 * @throws \RuntimeException
	 *
	 * @return \DOMXPath
	 */
	private function call(string $path, string $action, #[\SensitiveParameter] string $body): \DOMXPath {
		$curl = curl_init($this->url . $path);

		curl_setopt_array($curl, [
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => '<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>' . $body . '</soap:Body></soap:Envelope>',
			CURLOPT_HTTPHEADER     => ['Content-Type: text/xml; charset=utf-8', 'SOAPAction: "' . $action . '"', 'Accept: text/xml', 'Expect:'],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => 30,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_FOLLOWLOCATION => false
		]);

		$response = curl_exec($curl);
		$status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);

		if ($response === false) {
			throw new \RuntimeException('Could not reach the bank: ' . curl_error($curl));
		}

		$document = new \DOMDocument();

		$previous = libxml_use_internal_errors(true);
		$loaded = $response !== '' && $document->loadXML((string)$response, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if (!$loaded || $document->doctype) {
			throw new \RuntimeException('The bank answered with HTTP ' . $status . ' and no XML.');
		}

		$xpath = new \DOMXPath($document);

		$fault = trim((string)$xpath->evaluate("string(//*[local-name()='Fault']/faultstring)"));

		if ($fault !== '' || $status != 200) {
			throw new \RuntimeException('The bank answered with an error: ' . ($fault ?: 'HTTP ' . $status));
		}

		return $xpath;
	}

	/**
	 * @param \DOMXPath $answer
	 * @param string    $parent
	 * @param string    $name
	 *
	 * @return string
	 */
	private function find(\DOMXPath $answer, string $parent, string $name): string {
		return trim((string)$answer->evaluate("string(//*[local-name()='" . $parent . "']/*[local-name()='" . $name . "'])"));
	}

	/**
	 * @param string $text
	 *
	 * @return string
	 */
	private function escape(string $text): string {
		return htmlspecialchars(mb_scrub($text, 'UTF-8'), ENT_XML1 | ENT_QUOTES, 'UTF-8');
	}
}
