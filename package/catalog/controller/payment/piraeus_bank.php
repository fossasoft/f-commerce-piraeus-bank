<?php
namespace Fcommerce\Catalog\Controller\Extension\PiraeusBank\Payment;

use Fcommerce\System\Library\Extension\PiraeusBank\PiraeusClient;

/**
 * Class PiraeusBank
 *
 * The customer goes from the checkout to the page of the bank and comes back with a signed answer. Only an answer with a
 * good signature marks an order as paid. When the browser never comes back, the scheduled task asks the bank.
 */
class PiraeusBank extends \Fcommerce\System\Engine\Controller {
	private const ROUTE = 'extension/piraeus_bank/payment/piraeus_bank';

	/**
	 * The box in the checkout
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language(self::ROUTE);
		$this->load->model(self::ROUTE);
		$this->load->model('checkout/order');

		$data['language'] = $this->config->get('config_language');
		$data['test'] = $this->model_extension_piraeus_bank_payment_piraeus_bank->getMode() != 'live';
		$data['message'] = '';

		if (!empty($this->session->data['piraeus_bank_message'])) {
			$data['message'] = $this->language->get($this->session->data['piraeus_bank_message']);

			unset($this->session->data['piraeus_bank_message']);
		}

		$order_info = isset($this->session->data['order_id']) ? $this->model_checkout_order->getOrder((int)$this->session->data['order_id']) : [];

		$data['installments'] = [];

		$amount = $order_info ? (float)$this->model_extension_piraeus_bank_payment_piraeus_bank->amount($order_info) : 0.0;
		$most = $this->model_extension_piraeus_bank_payment_piraeus_bank->getInstallments($amount);

		for ($i = 1; $i <= $most && $most > 1; $i++) {
			$data['installments'][$i] = $i == 1 ? $this->language->get('text_once') : sprintf($this->language->get('text_installments'), $i, $this->currency->format($amount / $i, 'EUR', 1));
		}

		return $this->load->view(self::ROUTE, $data);
	}

	/**
	 * Get a ticket and send the customer to the bank
	 *
	 * @return void
	 */
	public function confirm(): void {
		$this->load->language(self::ROUTE);
		$this->load->model('checkout/order');
		$this->load->model(self::ROUTE);

		$json = [];

		$model = $this->model_extension_piraeus_bank_payment_piraeus_bank;
		$client = $model->getClient();
		$order_info = isset($this->session->data['order_id']) ? $this->model_checkout_order->getOrder((int)$this->session->data['order_id']) : [];
		$amount = $order_info ? $model->amount($order_info) : '';

		if (!$order_info || !$client || (float)$amount <= 0) {
			$json['error'] = $this->language->get('error_order');
		} elseif (($this->session->data['payment_method']['code'] ?? '') != 'piraeus_bank.piraeus_bank') {
			$json['error'] = $this->language->get('error_payment_method');
		} elseif ($model->isPaid((int)$order_info['order_id'])) {
			$json['redirect'] = $this->url->link('checkout/success', 'language=' . $this->config->get('config_language'), true);
		} elseif (isset($this->model_checkout_order->canPlace) && !$this->model_checkout_order->canPlace((int)$order_info['order_id'])) {
			// Sold out since the checkout was opened: say so before any money moves (f-commerce 2.15)
			$this->load->language('checkout/order');

			$this->session->data['error'] = $this->language->get('error_place');

			$json['redirect'] = $this->url->link('checkout/cart', 'language=' . $this->config->get('config_language'), true);
		}

		if (!$json) {
			$reference = $order_info['order_id'] . '-' . bin2hex(random_bytes(6));
			$installments = max(1, min($model->getInstallments((float)$amount), (int)($this->request->post['installments'] ?? 1)));

			$text = static fn (mixed $value): string => trim(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8'));

			$customer = ['name' => $text($order_info['firstname'] . ' ' . $order_info['lastname']), 'email' => $text($order_info['email']), 'telephone' => $text($order_info['telephone'])];

			foreach (['payment', 'shipping'] as $type) {
				foreach (['address_1', 'address_2', 'city', 'postcode', 'iso_code_2'] as $key) {
					$customer[$type . '_' . $key] = $text($order_info[$type . '_' . $key]);
				}
			}

			try {
				$model->addPayment([
					'order_id'     => $order_info['order_id'],
					'reference'    => $reference,
					'ticket'       => $client->getTicket($reference, $amount, $installments, PiraeusClient::customer($customer)),
					'acquirer_id'  => $client->getAcquirerId(),
					'pos_id'       => $client->getPosId(),
					'mode'         => $model->getMode(),
					'amount'       => $amount,
					'installments' => $installments
				]);

				// For the way back: the bank does not send the language
				$this->session->data['piraeus_bank_language'] = $this->config->get('config_language');

				$json = $client->getForm($reference, str_starts_with((string)$this->config->get('config_language'), 'el') ? 'el' : 'en');
			} catch (\RuntimeException $e) {
				$this->log->write('Piraeus Bank: order ' . $order_info['order_id'] . ': ' . $e->getMessage());

				$json['error'] = $this->language->get('error_bank');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * The customer comes back from the bank: paid, refused or cancelled. The bank knows only this one address.
	 *
	 * This request comes from another site, so the browser leaves out the shop's session cookie. The shop must not start a new
	 * session here, or the customer would lose the cart: a small page opens the next one from the shop's own address.
	 *
	 * @return void
	 */
	public function callback(): void {
		header_remove('Set-Cookie');

		// The signature covers the values as they were sent
		$post = array_map(static fn ($value): string => is_scalar($value) ? trim((string)$value) : '', $_POST);

		$this->load->model(self::ROUTE);

		$model = $this->model_extension_piraeus_bank_payment_piraeus_bank;
		$payment = isset($post['MerchantReference']) ? $model->getPayment($post['MerchantReference']) : [];
		$result = 'cancel';

		if ($payment && PiraeusClient::verify($post, $payment['ticket'], $payment['pos_id'], $payment['acquirer_id'])) {
			if (!$model->lock((int)$payment['order_id'])) {
				$result = 'waiting';
			} else {
				try {
					$result = $this->handle($payment['reference'], $post);
				} catch (\Throwable $e) {
					$this->log->write('Piraeus Bank: payment ' . $payment['reference'] . ': ' . $e->getMessage());

					$result = 'waiting';
				} finally {
					$model->unlock((int)$payment['order_id']);
				}
			}
		} elseif ($payment) {
			// Refusals can come without a signature. They change nothing in the shop, but the customer should see what happened.
			$this->log->write('Piraeus Bank: payment ' . $payment['reference'] . ' came back without a good signature, result ' . preg_replace('/[^\w .-]/', '', substr(($post['ResultCode'] ?? '') . ' ' . ($post['ResponseCode'] ?? '') . ' ' . ($post['StatusFlag'] ?? ''), 0, 60)));

			$result = PiraeusClient::isApproved($post) ? 'waiting' : 'failed';
		}

		$url = $this->url->link(self::ROUTE . '.finish', 'language=' . $this->config->get('config_language') . '&reference=' . rawurlencode($payment['reference'] ?? '') . '&result=' . $result, true);

		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="robots" content="noindex"><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8', false) . '"><title>…</title></head><body><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8', false) . '">…</a></body></html>');
	}

	/**
	 * A signed answer
	 *
	 * @param string                $reference
	 * @param array<string, string> $post
	 *
	 * @return string
	 */
	private function handle(string $reference, array $post): string {
		$model = $this->model_extension_piraeus_bank_payment_piraeus_bank;

		$payment = $model->getPayment($reference);

		if ($payment['status'] == 'paid') {
			return 'ok';
		}

		$iris = ($post['CardType'] ?? '') === '15' || strtoupper($post['PaymentMethod'] ?? '') === 'IRIS';

		if (PiraeusClient::isApproved($post)) {
			$model->complete($reference, [
				'transaction_id' => ($post['TransactionId'] ?? '') ?: ($post['SupportReferenceID'] ?? ''),
				'approval_code'  => $post['ApprovalCode'] ?? '',
				'method'         => $iris ? 'IRIS' : 'Card'
			]);

			return 'ok';
		}

		$message = trim(($post['ResponseDescription'] ?? '') ?: ($post['ResultDescription'] ?? ''));

		// IRIS that the bank of the customer has not settled yet
		if ($iris && ($post['ResponseCode'] ?? '') === '09') {
			if ($payment['status'] != 'pending') {
				$model->editPayment($reference, 'pending', ['method' => 'IRIS', 'message' => $message]);

				$this->load->model('checkout/order');
				$this->load->language(self::ROUTE, 'piraeus', $this->model_checkout_order->getOrder((int)$payment['order_id'])['language_code'] ?? '');

				$this->model_checkout_order->addHistory((int)$payment['order_id'], (int)$this->config->get('payment_piraeus_bank_pending_status_id') ?: 1, $this->language->get('piraeus_text_pending'), true);
			}

			return 'ok';
		}

		$model->editPayment($reference, 'failed', ['message' => $message, 'method' => $iris ? 'IRIS' : 'Card']);

		return 'failed';
	}

	/**
	 * The page after the payment, now with the customer's session
	 *
	 * @return void
	 */
	public function finish(): void {
		$this->load->model(self::ROUTE);

		$language = $this->session->data['piraeus_bank_language'] ?? $this->config->get('config_language');

		$payment = $this->model_extension_piraeus_bank_payment_piraeus_bank->getPayment((string)($this->request->get['reference'] ?? ''));

		$mine = $payment && (int)$payment['order_id'] == (int)($this->session->data['order_id'] ?? 0);

		if ($mine && in_array($payment['status'], ['paid', 'pending'])) {
			$this->response->redirect($this->url->link('checkout/success', 'language=' . $language, true));

			return;
		}

		$this->session->data['piraeus_bank_message'] = match ((string)($this->request->get['result'] ?? '')) {
			'ok', 'waiting' => 'text_waiting',
			'failed'        => 'text_failed',
			default         => 'text_cancelled'
		};

		$this->response->redirect($this->url->link('checkout/checkout', 'language=' . $language, true));
	}

	/**
	 * The scheduled task: ask the bank about payments whose answer did not arrive
	 *
	 * @return void
	 */
	public function cron(): void {
		if (!defined('FC_CRON')) {
			return;
		}

		$this->load->model(self::ROUTE);

		$model = $this->model_extension_piraeus_bank_payment_piraeus_bank;

		foreach ($model->getOpenPayments() as $payment) {
			$client = $model->getClient($payment['mode']);

			if (!$client || !$model->lock((int)$payment['order_id'])) {
				continue;
			}

			try {
				$answer = $client->followUp($payment['reference']);

				if ($answer['paid']) {
					$model->complete($payment['reference'], ['transaction_id' => $answer['transaction_id'], 'approval_code' => $answer['approval_code']]);

					$this->log->write('Piraeus Bank: payment ' . $payment['reference'] . ' was found paid at the bank.');
				} elseif ($payment['status'] == 'new') {
					$model->editPayment($payment['reference'], 'failed', ['message' => $answer['text']]);
				} else {
					// IRIS can take days: ask again
					$model->editPayment($payment['reference'], $payment['status'], ['message' => $answer['text']]);
				}
			} catch (\Throwable $e) {
				$this->log->write('Piraeus Bank: payment ' . $payment['reference'] . ': ' . $e->getMessage());

				$model->editPayment($payment['reference'], $model->getPayment($payment['reference'])['status'], ['message' => $e->getMessage()]);
			} finally {
				$model->unlock((int)$payment['order_id']);
			}
		}
	}
}
