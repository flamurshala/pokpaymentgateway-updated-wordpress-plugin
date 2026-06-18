<?php

namespace _PhpScoper49b7fb145456;

/**
 * WC_Gateway_Pok class
 *
 * @author   RPay
 * @package  WooCommerce Pok Payments Gateway
 * @since    1.0.0
 */
// Exit if accessed directly.
if (!\defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/../vendor/autoload.php';
// Don't redefine the functions if included multiple times.
try {
    if (!\function_exists('_PhpScoper49b7fb145456\GuzzleHttp\uri_template')) {
        require __DIR__ . '/../vendor/guzzlehttp/guzzle/src/functions.php';
    }
} catch (\Throwable $e) {
    \wc_get_logger()->error('POK plugin bootstrap failed: ' . $e->getMessage(), array(
        'source' => 'pok-gateway',
        'exception_class' => \get_class($e),
    ));
}
use _PhpScoper49b7fb145456\RPay\POK\PaymentsSdk\Api\MerchantsApi;
use _PhpScoper49b7fb145456\RPay\POK\PaymentsSdk\Configuration;
use _PhpScoper49b7fb145456\RPay\POK\PaymentsSdk\Api\AuthApi;
use _PhpScoper49b7fb145456\RPay\POK\PaymentsSdk\Model\LoginSdkPayload;
/**
 * Pok Gateway.
 *
 * @class    WC_Gateway_Pok
 * @version  1.2.0
 */
class WC_Gateway_Pok extends \WC_Payment_Gateway
{
    const LOG_SOURCE = 'pok-gateway';
    /**
     * Payment gateway instructions.
     * @var string
     *
     */
    protected $instructions;
    /**
     * Whether the gateway is visible for non-admin users.
     * @var boolean
     *
     */
    protected $hide_for_non_admin_users;
    /**
     * Unique id for the gateway.
     * @var string
     *
     */
    public $id = 'pok';
    private $keyId;
    private $keySecret;
    private $merchantId;
    private $useSandbox = \TRUE;
    private $configuration;
    private $httpClient = NULL;
    private $logger;
    /**
     * Constructor for the gateway.
     */
    public function __construct()
    {
        $this->icon = trailingslashit(\WP_PLUGIN_URL) . plugin_basename(\dirname(__FILE__)) . '/img/pok.png';
        $this->has_fields = \false;
        $this->supports = array('pre-orders', 'products');
        $this->method_title = _x('Pok Payment', 'Pok payment method', 'woocommerce-gateway-pok');
        $this->method_description = __('Reliable Card and POK payments', 'woocommerce-gateway-pok');
        // Load the settings.
        $this->init_form_fields();
        $this->init_settings();
        $this->logger = \wc_get_logger();
        // Define user set variables.
        $this->title = $this->get_option('title');
        $this->description = $this->get_option('description');
        $this->instructions = $this->get_option('instructions', $this->description);
        $this->hide_for_non_admin_users = $this->get_option('hide_for_non_admin_users');
        $this->useSandbox = \strcmp($this->get_option('testApi'), 'yes') == 0;
        $this->configuration = Configuration::getDefaultConfiguration(!$this->useSandbox);
        try {
            $this->httpClient = new GuzzleHttp\Client();
        } catch (\Throwable $e) {
            $this->log_error('POK HTTP client initialization failed.', array(), $e);
        }
        // Actions.
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        add_action('woocommerce_api_pok', array($this, 'update_order_status'));
    }
    /**
     * Initialise Gateway Settings Form Fields.
     */
    public function init_form_fields()
    {
        $this->form_fields = array(
            'enabled' => array(
                'title' => __('Enable/Disable', 'woocommerce'),
                'type' => 'checkbox',
                'label' => __('Enable POK Payment', 'woocommerce'),
                'default' => 'no',
            ),
            'title' => array(
                'title' => __('Title', 'woocommerce'),
                'type' => 'text',
                'description' => __('This controls the title which the user sees during checkout.', 'woocommerce'),
                'default' => __('POK', 'woocommerce'),
                'desc_tip' => \true,
            ),
            'description' => array(
                'title' => __('Customer Message', 'woocommerce'),
                'type' => 'textarea',
                'default' => '',
            ),
            'showIconOnCheckout' => array(
                'title' => __('Show Icon on Checkout', 'woocommerce'),
                'type' => 'checkbox',
                'label' => __('Display the POK icon in checkout payment methods.', 'woocommerce'),
                'default' => 'yes',
            ),
            'apiKeyId' => array(
                'title' => __('POK API keyId', 'woocommerce'),
                'type' => 'text',
                'description' => __('This supplies the api key id for POK. It can be retrieved from POK merchant panel.', 'woocommerce'),
                'default' => '',
            ),
            'apiKeySecret' => array(
                'title' => __('POK API keySecret', 'woocommerce'),
                'type' => 'password',
                'description' => __('This supplies the api key secret for POK. It can be retrieved from POK merchant panel.', 'woocommerce'),
                'default' => '',
            ),
            'merchantId' => array(
                'title' => __('POK API merchantId', 'woocommerce'),
                'type' => 'text',
                'description' => __('This supplies the merchant id for POK. It can be retrieved from POK merchant panel.', 'woocommerce'),
                'default' => '',
            ),
            'testApi' => array(
                'title' => __('Use POK test API', 'woocommerce'),
                'type' => 'checkbox',
                'description' => __('This specifies to use POK test API instead of live api.', 'woocommerce'),
                'default' => 'yes',
            ),
            'orderDescription' => array(
                'title' => __('Order Description', 'woocommerce'),
                'type' => 'text',
                'description' => __('This controls the description which the user sees during checkout.', 'woocommerce'),
                'default' => __('WooCommerce order', 'woocommerce'),
                'desc_tip' => \true,
            ),
            'expiresAfterMinutes' => array(
                'title' => __('Order expires after minutes', 'woocommerce'),
                'type' => 'number',
                'description' => __('This controls the time in minutes after which the order will expire.', 'woocommerce'),
                'default' => 10,
                'desc_tip' => \true,
            ),
            'splitWithMerchantId' => array(
                'title' => __('Split with merchant id', 'woocommerce'),
                'type' => 'text',
                'description' => __('This controls the id of the merchant to split the payment with.', 'woocommerce'),
                'default' => '',
                'desc_tip' => \true,
            ),
            'splitWithMerchantPercentage' => array(
                'title' => __('Split with merchant percentage', 'woocommerce'),
                'type' => 'number',
                'description' => __('This controls the percentage to split with other merchant.', 'woocommerce'),
                'default' => '',
                'desc_tip' => \true,
            ),
        );
    }
    public function get_icon()
    {
        if ('yes' !== $this->get_option('showIconOnCheckout', 'yes') || empty($this->icon)) {
            return '';
        }
        $icon = '<img src="' . \esc_url($this->icon) . '" alt="' . \esc_attr($this->get_title()) . '" style="max-height:24px;width:auto;vertical-align:middle;border-radius:4px;" />';
        return \apply_filters('woocommerce_gateway_icon', $icon, $this->id);
    }
    function setApiSettings()
    {
        $this->keyId = $this->get_option('apiKeyId');
        $this->keySecret = $this->get_option('apiKeySecret');
        $this->merchantId = $this->get_option('merchantId');
    }
    function loginSdk($keyId, $keySecret)
    {
        $authapi = new AuthApi($this->configuration, $this->httpClient);
        $payload = new LoginSdkPayload($keyId, $keySecret);
    
        try {
            $result = $authapi->login($payload);
            $this->configuration->setApiKey('Authorization', $result->getData()->getAccessToken());
            return true;
        } catch (\Throwable $e) {
            $this->log_error('POK loginSdk failed.', array(
                'merchant_id' => $this->merchantId,
                'sandbox' => $this->useSandbox ? 'yes' : 'no',
            ), $e);
            return false;
        }
    }
    /**
     * Process the payment and return the result.
     *
     * @param  int  $order_id
     * @return array
     */
    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);
        $this->setApiSettings();
    
        try {
            $createdSdkOrder = $this->createSdkOrder($order);
        } catch (\Throwable $e) {
            $this->log_error('POK process_payment failed.', array(
                'order_id'      => $order_id,
                'order_currency'=> $order ? $order->get_currency() : '',
                'order_total'   => $order ? $order->get_total() : '',
            ), $e);
    
            wc_add_notice(
                __('POK payment could not be initialized. Please try again or choose another payment method.', 'woocommerce-gateway-pok'),
                'error'
            );
    
            return array(
                'result'   => 'failure',
                'redirect' => ''
            );
        }
    
        $redirectUrl = add_query_arg(array(
            'firstName' => $order->get_billing_first_name(),
            'lastName'  => $order->get_billing_last_name(),
            'email'     => $order->get_billing_email(),
            'country'   => $order->get_billing_country(),
            'state'     => $order->get_billing_state(),
            'city'      => $order->get_billing_city(),
            'phone'     => $order->get_billing_phone(),
            'address'   => $order->get_billing_address_1(),
            'zip'       => $order->get_billing_postcode()
        ), $createdSdkOrder->getSelf()->getConfirmUrl());
    
        return array(
            'result'   => 'success',
            'redirect' => $redirectUrl
        );
    }
    public function update_order_status()
    {
        $orderId = isset($_GET['wcOrderId']) ? wc_clean(wp_unslash($_GET['wcOrderId'])) : '';
        if (!isset($orderId) || !\is_numeric($orderId)) {
            $this->log_error('POK callback received invalid order id.', array(
                'raw_order_id' => $orderId,
            ));
            return;
        }
        $order = wc_get_order((int) $orderId);
        if (!$order) {
            $this->log_error('POK callback could not find WooCommerce order.', array(
                'order_id' => (int) $orderId,
            ));
            return;
        }

        try {
            $order->payment_complete();
        } catch (\Throwable $e) {
            $this->log_error('POK callback failed to complete payment.', array(
                'order_id' => (int) $orderId,
            ), $e);
        }
    }
    public function createSdkOrder($wcOrder)
    {
        $loggedIn = $this->loginSdk($this->keyId, $this->keySecret);

        if (!$loggedIn) {
            throw new \Exception('POK authentication failed.');
        }

        $merchantsApi = new MerchantsApi($this->merchantId, $this->configuration);
        $orderId = $wcOrder->get_id();
        $orderNumber = $wcOrder->get_order_number();
        $amount = $wcOrder->get_total() - $wcOrder->get_shipping_total();
        $webhookUrl = add_query_arg('wcOrderId', $orderId, home_url('/wc-api/pok'));
        $successRedirectUrl = $this->get_return_url($wcOrder);
        $failRedirectUrl = add_query_arg(array(
            'pok_status' => 'failed',
            'pok_order'  => $orderId,
        ), home_url('/checkout-kicktick/#cfw-payment-method'));
        $products = [];
        $productsAmount = 0;
        $orderDescription = $this->get_option('orderDescription');
        $sdkOrderDescription = "{$orderDescription} {$orderNumber}";
        $expiresAfterMinutes = $this->get_option('expiresAfterMinutes');
        foreach ($wcOrder->get_items() as $item) {
            $itemName = $item->get_name();
            $itemQuantity = $item->get_quantity();
            $itemTotal = $item->get_total();
            $itemPrice = $itemTotal / $itemQuantity;
            $products[] = ['name' => $itemName, 'quantity' => $itemQuantity, 'price' => $itemPrice];
            $productsAmount += $itemTotal;
        }
        $sdkOrderInfo = ['description' => $sdkOrderDescription, 'currencyCode' => $wcOrder->get_currency(), 'autoCapture' => \true, 'webhookUrl' => $webhookUrl, 'redirectUrl' => $successRedirectUrl, 'failRedirectUrl' => $failRedirectUrl, 'shippingCost' => $wcOrder->get_shipping_total(), 'merchantCustomReference' => "{$orderId}", 'expiresAfterMinutes' => $expiresAfterMinutes];
        $totalAmount = $productsAmount;
        if ($productsAmount === $amount) {
            $sdkOrderInfo['products'] = $products;
        } else {
            $sdkOrderInfo['amount'] = $amount;
            $totalAmount = $amount;
        }
        $totalAmount += $sdkOrderInfo['shippingCost'];
        $splitWithMerchantId = $this->get_option('splitWithMerchantId');
        $splitWithMerchantPercentage = $this->get_option('splitWithMerchantPercentage');
        if ($splitWithMerchantId && $splitWithMerchantPercentage) {
            $splitWithAmount = $splitWithMerchantPercentage / 100 * $totalAmount;
            $splitWithInfo = ['merchantId' => $splitWithMerchantId, 'amount' => $splitWithAmount];
            $sdkOrderInfo['splitWith'] = $splitWithInfo;
        }
       
         $body = new \_PhpScoper49b7fb145456\RPay\POK\PaymentsSdk\Model\CreateSdkOrderPayload($sdkOrderInfo);
         $this->logger->info('POK create order request', array(
             'source' => self::LOG_SOURCE,
             'order_id' => $orderId,
             'currency' => $wcOrder->get_currency(),
             'amount' => $amount,
             'merchant_id' => $this->merchantId,
             'sandbox' => $this->useSandbox ? 'yes' : 'no',
             'payload' => $sdkOrderInfo,
         ));
         try {
            $result = $merchantsApi->createOrder($body);
        } catch (\Throwable $e) {
            $this->log_error('POK createOrder failed.', array(
                'order_id' => $orderId,
                'currency' => $wcOrder->get_currency(),
                'amount' => $amount,
            ), $e);
            throw $e;
        }
        $createdSdkOrder = $result->getData()->getSdkOrder();
        return $createdSdkOrder;
    }

    private function log_error($message, $context = array(), $exception = null)
    {
        if (!$this->logger) {
            $this->logger = \wc_get_logger();
        }

        $finalContext = \array_merge(array('source' => self::LOG_SOURCE), $context);
        if ($exception instanceof \Throwable) {
            $finalContext['exception_class'] = \get_class($exception);
            $finalContext['exception_message'] = $exception->getMessage();
        }

        $this->logger->error($message, $finalContext);
    }
}
/**
 * Pok Gateway.
 *
 * @class    WC_Gateway_Pok
 * @version  1.2.0
 */
\class_alias('_PhpScoper49b7fb145456\WC_Gateway_Pok', 'WC_Gateway_Pok', \false);
