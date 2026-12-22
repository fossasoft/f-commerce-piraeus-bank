<?php
// Heading
$_['heading_title'] = 'Piraeus Bank';

// Text
$_['text_extension']      = 'Extensions';
$_['text_success']        = 'Success: You have changed Piraeus Bank!';
$_['text_edit']           = 'Card and IRIS payments';
$_['text_test']           = 'Test: the test account of the bank, no money moves';
$_['text_live']           = 'Live: real payments';
$_['text_all_zones']      = 'All zones';
$_['text_addresses']      = 'Addresses for the bank';
$_['text_addresses_help'] = 'Send these to the bank (Euronet Merchant Services) when they set up your account, together with the IP address of your server. Ask for the answer with POST.';
$_['text_no_payments']    = 'The customer has not gone to the bank.';
$_['text_test_short']     = 'Test';
$_['text_approval']       = 'Approval';
$_['text_installments']   = '%s installments';
$_['text_refund']         = 'Give money back from the bank\'s own page, and change the status of the order here.';
$_['text_status_new']     = 'Not paid';
$_['text_status_pending'] = 'IRIS: waiting';
$_['text_status_paid']    = 'Paid';
$_['text_status_failed']  = 'Refused';
$_['text_found']          = 'The bank has this payment as paid, transaction %s. The scheduled tasks of the shop mark the order within the hour.';
$_['text_not_found']      = 'The bank has not taken this payment. %s';
$_['text_live_help']      = 'The account the bank gave you for real payments.';
$_['text_test_help']      = 'The account the bank gave you for tests. It has its own numbers and password.';

// Tab
$_['tab_general']  = 'Piraeus Bank';
$_['tab_live']     = 'Live account';
$_['tab_test']     = 'Test account';
$_['tab_checkout'] = 'Checkout';
$_['tab_order']    = 'Orders';

// Column
$_['column_reference']  = 'Payment';
$_['column_status']     = 'Status';
$_['column_amount']     = 'Amount';
$_['column_date_added'] = 'Date';
$_['column_action']     = 'Action';

// Entry
$_['entry_status']            = 'Status';
$_['entry_mode']              = 'Mode';
$_['entry_installments']      = 'Installments';
$_['entry_acquirer_id']       = 'Acquirer ID';
$_['entry_merchant_id']       = 'Merchant ID';
$_['entry_pos_id']            = 'POS ID';
$_['entry_username']          = 'Username';
$_['entry_password']          = 'Password';
$_['entry_name']              = 'Name in the checkout (%s)';
$_['entry_geo_zone_id']       = 'Geo zone';
$_['entry_sort_order']        = 'Sort order';
$_['entry_order_status_id']   = 'After a payment';
$_['entry_pending_status_id'] = 'While IRIS is waiting';
$_['entry_check_status_id']   = 'When the order changed while paying';
$_['entry_referrer']          = 'Referrer URL';
$_['entry_callback']          = 'Success, failure and backlink URL';

// Help
$_['help_installments']      = 'From which amount, and up to how many. "100:3, 300:6" means up to 3 from 100 € and up to 6 from 300 €. Leave it empty for none. The bank must turn them on in your account.';
$_['help_password']          = 'It is never shown again.';
$_['help_name']              = 'Leave it empty for "Card or IRIS".';
$_['help_pending_status_id'] = 'Some IRIS payments settle later. The shop asks the bank each hour.';
$_['help_check_status_id']   = 'The customer changed the cart in another tab and paid the old total. Look at these orders before you send them.';

// Button
$_['button_check'] = 'Ask the bank';
$_['button_copy']  = 'Copy';

// Error
$_['error_permission']   = 'Warning: You do not have permission to change Piraeus Bank!';
$_['error_warning']      = 'Warning: Please check the form carefully for errors!';
$_['error_required']     = 'Required!';
$_['error_https']        = 'The bank needs a shop with https.';
$_['error_installments'] = 'Write it like 100:3, 300:6';
$_['error_payment']      = 'This payment does not exist!';
$_['error_account']      = 'The account of this payment is not complete in the settings.';
