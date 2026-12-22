<?php
namespace Fcommerce\Admin\Model\Extension\PiraeusBank\Payment;

use Fcommerce\System\Library\Extension\PiraeusBank\PiraeusClient;

/**
 * Class PiraeusBank
 *
 * Can be loaded using $this->load->model('extension/piraeus_bank/payment/piraeus_bank');
 */
class PiraeusBank extends \Fcommerce\System\Engine\Model {
	/**
	 * Install
	 *
	 * @return void
	 */
	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "piraeus_bank_payment` (
			`piraeus_bank_payment_id` int(11) NOT NULL AUTO_INCREMENT,
			`order_id` int(11) NOT NULL,
			`reference` varchar(50) NOT NULL,
			`ticket` varchar(128) NOT NULL,
			`acquirer_id` varchar(16) NOT NULL,
			`pos_id` varchar(32) NOT NULL,
			`mode` varchar(4) NOT NULL,
			`amount` decimal(15,2) NOT NULL,
			`installments` int(3) NOT NULL DEFAULT '1',
			`status` varchar(16) NOT NULL,
			`transaction_id` varchar(64) NOT NULL DEFAULT '',
			`approval_code` varchar(32) NOT NULL DEFAULT '',
			`method` varchar(16) NOT NULL DEFAULT '',
			`message` varchar(255) NOT NULL DEFAULT '',
			`date_added` datetime NOT NULL,
			`date_modified` datetime NOT NULL,
			PRIMARY KEY (`piraeus_bank_payment_id`),
			UNIQUE KEY `reference` (`reference`),
			KEY `order_id` (`order_id`),
			KEY `status` (`status`, `date_added`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	/**
	 * @param int $order_id
	 *
	 * @return array<int, array<string, mixed>> newest first
	 */
	public function getPayments(int $order_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "piraeus_bank_payment` WHERE `order_id` = '" . (int)$order_id . "' ORDER BY `piraeus_bank_payment_id` DESC")->rows;
	}

	/**
	 * @param int $piraeus_bank_payment_id
	 *
	 * @return array<string, mixed>
	 */
	public function getPayment(int $piraeus_bank_payment_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "piraeus_bank_payment` WHERE `piraeus_bank_payment_id` = '" . (int)$piraeus_bank_payment_id . "'")->row;
	}

	/**
	 * @param string $mode test or live
	 *
	 * @throws \InvalidArgumentException when the account is not complete
	 *
	 * @return PiraeusClient
	 */
	public function getClient(string $mode): PiraeusClient {
		$credentials = [];

		foreach (['acquirer_id', 'merchant_id', 'pos_id', 'username', 'password'] as $key) {
			$credentials[$key] = trim(html_entity_decode((string)$this->config->get('payment_piraeus_bank_' . $mode . '_' . $key), ENT_QUOTES, 'UTF-8'));
		}

		return new PiraeusClient($credentials, defined('PIRAEUS_BANK_URL') ? (string)constant('PIRAEUS_BANK_URL') : PiraeusClient::URL);
	}
}
