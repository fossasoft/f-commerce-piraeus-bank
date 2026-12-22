<?php
// Stands in for the two web services of the bank. Run it with: php -S 127.0.0.1:9300 stub.php
// and put define('PIRAEUS_BANK_URL', 'http://127.0.0.1:9300'); in config.php and admin/config.php of a development shop.
// The ticket is the MD5 of the reference, so a test can sign its own answers. Requests go to the file in PIRAEUS_STUB_LOG.
$body = (string)file_get_contents('php://input');
$field = static fn (string $name): string => preg_match('~<' . $name . '>(.*?)</' . $name . '>~s', $body, $match) ? html_entity_decode($match[1], ENT_XML1 | ENT_QUOTES) : '';

if ($log = getenv('PIRAEUS_STUB_LOG')) {
	file_put_contents($log, $_SERVER['REQUEST_URI'] . ' ' . ($_SERVER['HTTP_SOAPACTION'] ?? '') . ' ' . $body . "\n", FILE_APPEND);
}

header('Content-Type: text/xml; charset=utf-8');

$envelope = static fn (string $xml): string => '<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>' . $xml . '</soap:Body></soap:Envelope>';

$right = $field('Password') === md5('p&ss"word');
$reference = $field('MerchantReference');

if (str_ends_with($_SERVER['REQUEST_URI'], 'issuer.asmx')) {
	echo $envelope('<IssueNewTicketResponse xmlns="http://piraeusbank.gr/paycenter/redirection"><IssueNewTicketResult>' . ($right ? '<ResultCode>0</ResultCode><ResultDescription/><TranTicket>' . md5($reference) . '</TranTicket><Timestamp>2026-01-01T00:00:00</Timestamp><MinutesToExpiration>30</MinutesToExpiration>' : '<ResultCode>100</ResultCode><ResultDescription>Authentication failed</ResultDescription>') . '</IssueNewTicketResult></IssueNewTicketResponse>');

	exit;
}

// Follow-up: the file "paid" next to this one lists the references that were paid
$paid = in_array($reference, @file(__DIR__ . '/paid', FILE_IGNORE_NEW_LINES) ?: []);

echo $envelope('<ProcessTransactionResponse xmlns="http://piraeusbank.gr/paycenter"><TransactionResponse xmlns="http://piraeusbank.gr/paycenter/1.0"><Header><ResultCode>' . (!$right ? '100' : ($paid ? '0' : '1010')) . '</ResultCode><ResultDescription>' . ($paid ? 'No Error' : 'Transaction not found') . '</ResultDescription></Header><Body><TransactionInfo><MerchantReference>' . $reference . '</MerchantReference>' . ($paid ? '<StatusFlag>Success</StatusFlag><ResponseCode>00</ResponseCode><TransactionID>777001</TransactionID><ApprovalCode>FOL123</ApprovalCode>' : '') . '</TransactionInfo></Body></TransactionResponse></ProcessTransactionResponse>');
