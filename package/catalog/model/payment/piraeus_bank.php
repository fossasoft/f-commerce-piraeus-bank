<?php
namespace Fcommerce\Catalog\Model\Extension\PiraeusBank\Payment;

use Fcommerce\System\Library\Extension\PiraeusBank\PiraeusClient;

/**
 * Class PiraeusBank
 *
 * Can be loaded using $this->load->model('extension/piraeus_bank/payment/piraeus_bank');
 *
 * A payment is new, pending (IRIS that is not settled yet), paid, or failed.
 */
class PiraeusBank extends \Fcommerce\System\Engine\Model {
	/**
	 * Get Methods
	 *
	 * @param array<string, mixed> $address
	 *
	 * @return array<string, mixed>
	 */
	public function getMethods(array $address = []): array {
		// The account of the bank takes euro
		if ($this->cart->hasSubscription() || ($this->session->data['currency'] ?? '') != 'EUR' || !$this->getClient()) {
			return [];
		}

		if ($this->config->get('payment_piraeus_bank_geo_zone_id') && $this->config->get('config_checkout_payment_address')) {
			$this->load->model('localisation/geo_zone');

			if (!$this->model_localisation_geo_zone->getGeoZone((int)$this->config->get('payment_piraeus_bank_geo_zone_id'), (int)($address['country_id'] ?? 0), (int)($address['zone_id'] ?? 0), (string)($address['postcode'] ?? ''))) {
				return [];
			}
		}

		$this->load->language('extension/piraeus_bank/payment/piraeus_bank');

		$name = (string)$this->config->get('payment_piraeus_bank_name_' . $this->config->get('config_language_id')) ?: $this->language->get('text_card');

		return [
			'code'       => 'piraeus_bank',
			'name'       => $name,
			'option'     => ['piraeus_bank' => ['code' => 'piraeus_bank.piraeus_bank', 'name' => $name]],
			'sort_order' => $this->config->get('payment_piraeus_bank_sort_order')
		];
	}

	/**
	 * @param string $mode test or live, empty for the one that is on
	 *
	 * @return PiraeusClient|null null when the settings are not complete
	 */
	public function getClient(string $mode = ''): ?PiraeusClient {
		$mode = $mode ?: $this->getMode();

		$credentials = [];

		foreach (['acquirer_id', 'merchant_id', 'pos_id', 'username', 'password'] as $key) {
			$credentials[$key] = trim(html_entity_decode((string)$this->config->get('payment_piraeus_bank_' . $mode . '_' . $key), ENT_QUOTES, 'UTF-8'));
		}

		try {
			// define('PIRAEUS_BANK_URL', ...) in config.php points a development shop to a stub
			return new PiraeusClient($credentials, defined('PIRAEUS_BANK_URL') ? (string)constant('PIRAEUS_BANK_URL') : PiraeusClient::URL);
		} catch (\InvalidArgumentException $e) {
			return null;
		}
	}

	/**
	 * @return string
	 */
	public function getMode(): string {
		return $this->config->get('payment_piraeus_bank_mode') == 'live' ? 'live' : 'test';
	}

	/**
	 * The most installments for an amount, from lines such as "100:3" (from 100 euro, up to 3)
	 *
	 * @param float $amount
	 *
	 * @return int
	 */
	public function getInstallments(float $amount): int {
		$installments = 1;
		$from = -1.0;

		foreach (preg_split('/[\s,;]+/', (string)$this->config->get('payment_piraeus_bank_installments')) ?: [] as $rule) {
			if (preg_match('/^(\d+(?:\.\d+)?):(\d+)$/', $rule, $match) && $amount >= (float)$match[1] && (float)$match[1] > $from) {
				$from = (float)$match[1];
				$installments = max(1, min(60, (int)$match[2]));
			}
		}

		return $installments;
	}

	/**
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	public function addPayment(array $data): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "piraeus_bank_payment` SET `order_id` = '" . (int)$data['order_id'] . "', `reference` = '" . $this->db->escape($data['reference']) . "', `ticket` = '" . $this->db->escape($data['ticket']) . "', `acquirer_id` = '" . $this->db->escape($data['acquirer_id']) . "', `pos_id` = '" . $this->db->escape($data['pos_id']) . "', `mode` = '" . $this->db->escape($data['mode']) . "', `amount` = '" . $this->db->escape($data['amount']) . "', `installments` = '" . (int)$data['installments'] . "', `status` = 'new', `date_added` = NOW(), `date_modified` = NOW()");
	}

	/**
	 * @param string $reference
	 *
	 * @return array<string, mixed>
	 */
	public function getPayment(string $reference): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "piraeus_bank_payment` WHERE `reference` = '" . $this->db->escape($reference) . "'")->row;
	}

	/**
	 * Payments without a clear answer, for the scheduled task. The page of the bank stays open for up to half an hour.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getOpenPayments(): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "piraeus_bank_payment` WHERE `status` IN ('new', 'pending') AND `date_added` < DATE_SUB(NOW(), INTERVAL 40 MINUTE) AND `date_added` > DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY `date_modified` LIMIT 20")->rows;
	}

	/**
	 * Has the order been paid?
	 *
	 * @param int    $order_id
	 * @param string $reference leave this try out
	 *
	 * @return bool
	 */
	public function isPaid(int $order_id, string $reference = ''): bool {
		return (bool)$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "piraeus_bank_payment` WHERE `order_id` = '" . (int)$order_id . "' AND `reference` != '" . $this->db->escape($reference) . "' AND `status` = 'paid' LIMIT 1")->num_rows;
	}

	/**
	 * @param string                $reference
	 * @param string                $status
	 * @param array<string, string> $data transaction_id, approval_code, method, message
	 *
	 * @return void
	 */
	public function editPayment(string $reference, string $status, array $data = []): void {
		$sql = '';

		foreach (['transaction_id' => 64, 'approval_code' => 32, 'method' => 16, 'message' => 255] as $key => $length) {
			if (isset($data[$key])) {
				$sql .= ", `" . $key . "` = '" . $this->db->escape(mb_substr($data[$key], 0, $length)) . "'";
			}
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "piraeus_bank_payment` SET `status` = '" . $this->db->escape($status) . "'" . $sql . ", `date_modified` = NOW() WHERE `reference` = '" . $this->db->escape($reference) . "'");
	}

	/**
	 * The bank has the money: mark the payment and the order. Call it with the lock of the order.
	 *
	 * @param string                $reference
	 * @param array<string, string> $data transaction_id, approval_code, method
	 *
	 * @return void
	 */
	public function complete(string $reference, array $data): void {
		$payment = $this->getPayment($reference);

		if (!$payment || $payment['status'] == 'paid') {
			return;
		}

		$this->load->model('checkout/order');

		$order_id = (int)$payment['order_id'];
		$order_info = $this->model_checkout_order->getOrder($order_id);
		$twice = $this->isPaid($order_id, $reference);

		$this->editPayment($reference, 'paid', ['message' => ''] + $data);

		if (!$order_info) {
			$this->log->write('Piraeus Bank: payment ' . $reference . ' is paid, but its order is gone.');

			return;
		}

		// In the language of the order: the customer reads it
		$this->load->language('extension/piraeus_bank/payment/piraeus_bank', 'piraeus', $order_info['language_code']);

		$comment = sprintf($this->language->get('piraeus_text_paid'), $data['transaction_id'], $data['approval_code']);
		$order_status_id = (int)$this->config->get('payment_piraeus_bank_order_status_id') ?: (int)$this->config->get('config_order_status_id');

		// The customer can change the cart, or pay twice, in another tab. The money is already taken, so a person must look.
		if ($twice) {
			$this->log->write('Piraeus Bank: order ' . $order_id . ' was paid twice, see payment ' . $reference . '.');

			$this->model_checkout_order->addHistory($order_id, (int)$order_info['order_status_id'], $this->language->get('piraeus_text_twice') . ' ' . $comment);

			return;
		}

		$changed = $this->amount($order_info) != $payment['amount'];

		if ($changed) {
			$this->log->write('Piraeus Bank: order ' . $order_id . ' has changed, ' . $payment['amount'] . ' was paid.');

			$order_status_id = (int)$this->config->get('payment_piraeus_bank_check_status_id') ?: $order_status_id;
		}

		$this->model_checkout_order->editTransactionId($order_id, $data['transaction_id']);

		try {
			$this->model_checkout_order->addHistory($order_id, $order_status_id, $comment, true);

			if ($changed) {
				// Only for the shop
				$this->model_checkout_order->addHistory($order_id, $order_status_id, sprintf($this->language->get('piraeus_text_changed'), $payment['amount']));
			}
		} catch (\Throwable $e) {
			// Something after the order, such as an email, went wrong: the order is still paid
			$now = (int)($this->model_checkout_order->getOrder($order_id)['order_status_id'] ?? 0);

			if (!$now || $now == (int)$order_info['order_status_id']) {
				// The next message or the scheduled task tries again
				$this->editPayment($reference, 'pending');

				throw $e;
			}

			$this->log->write('Piraeus Bank: order ' . $order_id . ' is paid, but: ' . $e->getMessage());
		}
	}

	/**
	 * The total of an order in euro, as the bank wants it
	 *
	 * @param array<string, mixed> $order_info
	 *
	 * @return string
	 */
	public function amount(array $order_info): string {
		return $order_info['currency_code'] == 'EUR' ? number_format(round((float)$order_info['total'] * (float)$order_info['currency_value'], 2), 2, '.', '') : '';
	}

	/**
	 * One message about an order at a time
	 *
	 * @param int $order_id
	 *
	 * @return bool
	 */
	public function lock(int $order_id): bool {
		return (bool)$this->db->query("SELECT GET_LOCK('" . $this->db->escape($this->lockName($order_id)) . "', 15) AS `locked`")->row['locked'];
	}

	/**
	 * @param int $order_id
	 *
	 * @return void
	 */
	public function unlock(int $order_id): void {
		$this->db->query("SELECT RELEASE_LOCK('" . $this->db->escape($this->lockName($order_id)) . "')");
	}

	/**
	 * @param int $order_id
	 *
	 * @return string up to 64 characters
	 */
	private function lockName(int $order_id): string {
		return substr(DB_DATABASE . '.' . DB_PREFIX, 0, 40) . 'piraeus.' . $order_id;
	}
}
