<?php
namespace Fcommerce\Admin\Controller\Extension\PiraeusBank\Payment;

use Fcommerce\System\Library\SettingForm;

/**
 * Class PiraeusBank
 *
 * Settings, and the Piraeus Bank tab on the order page
 */
class PiraeusBank extends \Fcommerce\System\Engine\Controller {
	private const ROUTE = 'extension/piraeus_bank/payment/piraeus_bank';

	/**
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function tabs(): array {
		$this->load->model('localisation/order_status');
		$this->load->model('localisation/geo_zone');
		$this->load->model('localisation/language');

		$statuses = array_column($this->model_localisation_order_status->getOrderStatuses(), 'name', 'order_status_id');

		$names = [];

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$names['payment_piraeus_bank_name_' . $language['language_id']] = ['type' => 'text', 'label' => sprintf($this->language->get('entry_name'), $language['name']), 'help' => $this->language->get('help_name')];
		}

		$account = static function (string $mode): array {
			return [
				'payment_piraeus_bank_' . $mode . '_acquirer_id' => ['type' => 'text', 'default' => '14'],
				'payment_piraeus_bank_' . $mode . '_merchant_id' => ['type' => 'text'],
				'payment_piraeus_bank_' . $mode . '_pos_id'      => ['type' => 'text'],
				'payment_piraeus_bank_' . $mode . '_username'    => ['type' => 'text'],
				'payment_piraeus_bank_' . $mode . '_password'    => ['type' => 'secret']
			];
		};

		$tabs = [
			'general' => [
				'payment_piraeus_bank_status'       => ['type' => 'switch'],
				'payment_piraeus_bank_mode'         => ['type' => 'select', 'options' => ['test' => $this->language->get('text_test'), 'live' => $this->language->get('text_live')]],
				'payment_piraeus_bank_installments' => ['type' => 'text', 'placeholder' => '100:3, 300:6']
			],
			'live' => $account('live'),
			'test' => $account('test'),
			'checkout' => $names + [
				'payment_piraeus_bank_geo_zone_id' => ['type' => 'select', 'options' => [0 => $this->language->get('text_all_zones')] + array_column($this->model_localisation_geo_zone->getGeoZones(), 'name', 'geo_zone_id')],
				'payment_piraeus_bank_sort_order'  => ['type' => 'number', 'default' => 1]
			],
			'order' => [
				'payment_piraeus_bank_order_status_id'   => ['type' => 'select', 'options' => $statuses, 'default' => 2],
				'payment_piraeus_bank_pending_status_id' => ['type' => 'select', 'options' => $statuses, 'default' => 1],
				'payment_piraeus_bank_check_status_id'   => ['type' => 'select', 'options' => $statuses, 'default' => 1]
			]
		];

		// The two accounts share their texts
		foreach (['live', 'test'] as $mode) {
			foreach ($tabs[$mode] as $name => &$field) {
				$key = substr($name, strlen('payment_piraeus_bank_' . $mode . '_'));

				$field['label'] = $this->language->get('entry_' . $key);
				$field['help'] = $key == 'password' ? $this->language->get('help_password') : '';
			}

			unset($field);
		}

		return $tabs;
	}

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language(self::ROUTE);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('plugin/extension', $token . '&type=payment')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link(self::ROUTE, $token)]
		];

		$this->load->model('setting/setting');

		$data['setting_tabs'] = SettingForm::build($this->language, $this->tabs(), $this->model_setting_setting->getSetting('payment_piraeus_bank'), 'payment_piraeus_bank_');

		$data['callback'] = HTTP_CATALOG . 'index.php?route=' . self::ROUTE . '.callback';
		$data['checkout'] = HTTP_CATALOG . 'index.php?route=checkout/checkout';

		$data['save'] = $this->url->link(self::ROUTE . '.save', $token);
		$data['back'] = $this->url->link('plugin/extension', $token . '&type=payment');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language(self::ROUTE);
		$this->load->model('setting/setting');

		$json = [];

		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$values = SettingForm::values($this->tabs(), $this->request->post, $this->model_setting_setting->getSetting('payment_piraeus_bank'));

		$mode = $values['payment_piraeus_bank_mode'];

		if (!$json && $values['payment_piraeus_bank_status']) {
			foreach (['acquirer_id', 'merchant_id', 'pos_id', 'username', 'password'] as $key) {
				if ($values['payment_piraeus_bank_' . $mode . '_' . $key] === '') {
					$json['error']['payment_piraeus_bank_' . $mode . '_' . $key] = $this->language->get('error_required');
				}
			}

			if ($mode == 'live' && !str_starts_with(HTTP_CATALOG, 'https://')) {
				$json['error']['payment_piraeus_bank_mode'] = $this->language->get('error_https');
			}
		}

		if (!isset($json['error']['warning']) && !preg_match('/^(\d+(\.\d+)?:\d+([\s,;]+|$))*$/D', $values['payment_piraeus_bank_installments'])) {
			$json['error']['payment_piraeus_bank_installments'] = $this->language->get('error_installments');
		}

		if (!$json) {
			$this->model_setting_setting->editSetting('payment_piraeus_bank', $values);

			$json['success'] = $this->language->get('text_success');
		} elseif (!isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Install
	 *
	 * @return void
	 */
	public function install(): void {
		if (!$this->user->hasPermission('modify', 'extension/payment')) {
			return;
		}

		$this->load->model(self::ROUTE);

		$this->model_extension_piraeus_bank_payment_piraeus_bank->install();

		$this->load->model('setting/cron');

		$this->model_setting_cron->deleteCronByCode('piraeus_bank');
		$this->model_setting_cron->addCron('piraeus_bank', 'Asks Piraeus Bank about payments whose answer did not arrive.', 'hour', self::ROUTE . '.cron', true);
	}

	/**
	 * Uninstall
	 *
	 * The payments stay.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		if ($this->user->hasPermission('modify', 'extension/payment')) {
			$this->load->model('setting/cron');

			$this->model_setting_cron->deleteCronByCode('piraeus_bank');
		}
	}

	/**
	 * The tab on the order page
	 *
	 * @return string
	 */
	public function order(): string {
		$this->load->language(self::ROUTE);
		$this->load->model(self::ROUTE);

		$data['payments'] = [];

		foreach ($this->model_extension_piraeus_bank_payment_piraeus_bank->getPayments((int)($this->request->get['order_id'] ?? 0)) as $payment) {
			unset($payment['ticket']);

			$data['payments'][] = [
				'text'       => $this->language->get('text_status_' . $payment['status']),
				'message'    => htmlspecialchars($payment['message'], ENT_QUOTES, 'UTF-8'),
				'date_added' => date($this->language->get('datetime_format'), strtotime($payment['date_added']))
			] + $payment;
		}

		$data['check'] = $this->url->link(self::ROUTE . '.check', 'user_token=' . $this->session->data['user_token'], true);

		return $this->load->view('extension/piraeus_bank/payment/piraeus_bank_order', $data);
	}

	/**
	 * Ask the bank about a payment. The scheduled task marks the order, as it does for every payment without an answer.
	 *
	 * @return void
	 */
	public function check(): void {
		$this->load->language(self::ROUTE);
		$this->load->model(self::ROUTE);

		$json = [];

		$model = $this->model_extension_piraeus_bank_payment_piraeus_bank;
		$payment = $model->getPayment((int)($this->request->post['piraeus_bank_payment_id'] ?? 0));

		if (!$this->user->hasPermission('access', self::ROUTE)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$payment) {
			$json['error'] = $this->language->get('error_payment');
		} else {
			try {
				$answer = $model->getClient($payment['mode'])->followUp($payment['reference']);

				$json['success'] = $answer['paid'] ? sprintf($this->language->get('text_found'), htmlspecialchars($answer['transaction_id'], ENT_QUOTES, 'UTF-8')) : sprintf($this->language->get('text_not_found'), htmlspecialchars($answer['text'], ENT_QUOTES, 'UTF-8'));
			} catch (\InvalidArgumentException $e) {
				$json['error'] = $this->language->get('error_account');
			} catch (\RuntimeException $e) {
				$json['error'] = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
