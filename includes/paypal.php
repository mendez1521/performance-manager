<?php
/**
 * Integración con PayPal Checkout (Orders API v2).
 * Usa credenciales OAuth2 de cliente (PAYPAL_CLIENT_ID / PAYPAL_CLIENT_SECRET)
 * y PAYPAL_MODE para elegir entre sandbox y live.
 */

if (!function_exists('paypal_configured')) {

    /** ¿Están las credenciales configuradas (para poder cobrar por PayPal)? */
    function paypal_configured()
    {
        $creds = paypal_credentials_from_db();
        return !empty($creds['client_id']) && !empty($creds['secret']);
    }

    /** URL base de la API según el modo. */
    function paypal_api_base()
    {
        $creds = paypal_credentials_from_db();
        $mode = !empty($creds['mode']) ? $creds['mode'] : 'sandbox';
        return $mode === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }

    /** Ejecuta una petición cURL a la API de PayPal. */
    function paypal_request($method, $path, $accessToken, $payload = null)
    {
        $base = paypal_api_base();
        $ch = curl_init($base . $path);
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $accessToken,
        ];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST   => $method,
            CURLOPT_HTTPHEADER      => $headers,
            CURLOPT_TIMEOUT         => 45,
            CURLOPT_SSL_VERIFYPEER  => true,
        ]);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }
        $response = curl_exec($ch);
        $http    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err     = curl_error($ch);
        curl_close($ch);

        if ($err) {
            throw new RuntimeException('Error de conexión con PayPal: ' . $err);
        }
        $json = json_decode($response, true);
        return [$http, is_array($json) ? $json : []];
    }

    /** Obtiene un token OAuth2 (client_credentials) de PayPal. */
    function paypal_token()
    {
        $creds = paypal_credentials_from_db();
        $base  = paypal_api_base();
        $ch = curl_init($base . '/v1/oauth2/token');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_USERPWD        => $creds['client_id'] . ':' . $creds['secret'],
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_POSTFIELDS     => 'grant_type=client_credentials',
            CURLOPT_TIMEOUT        => 45,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $response = curl_exec($ch);
        $http     = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err      = curl_error($ch);
        curl_close($ch);

        if ($err) {
            throw new RuntimeException('Error de conexión con PayPal: ' . $err);
        }
        $json = json_decode($response, true);
        if ($http !== 200 || empty($json['access_token'])) {
            throw new RuntimeException('No se pudo autenticar con PayPal (código ' . $http . '). Revisa las credenciales.');
        }
        return $json['access_token'];
    }

    /**
     * Crea una orden de pago en PayPal.
     *
     * @param float  $amount      Monto a cobrar.
     * @param string $description Concepto / detalle.
     * @param string $returnUrl   Devuelve aquí si el comprador aprueba.
     * @param string $cancelUrl   Devuelve aquí si el comprador cancela.
     * @return array ['id','approve_link','status']
     */
    function paypal_create_order($amount, $description, $returnUrl, $cancelUrl)
    {
        $token = paypal_token();
        $payload = [
            'intent' => 'CAPTURE',
            'purchase_units' => [
                [
                    'amount' => [
                        'value'         => number_format((float)$amount, 2, '.', ''),
                        'currency_code' => defined('PAYPAL_CURRENCY') ? PAYPAL_CURRENCY : 'USD',
                    ],
                    'description' => $description,
                ],
            ],
            'application_context' => [
                'return_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
                'user_action' => 'PAY_NOW',
            ],
        ];
        [$http, $json] = paypal_request('POST', '/v2/checkout/orders', $token, $payload);
        if ($http >= 400 || empty($json['id'])) {
            $msg = $json['message'] ?? ('HTTP ' . $http);
            throw new RuntimeException('PayPal no pudo crear la orden: ' . $msg);
        }
        $approve = '';
        foreach (($json['links'] ?? []) as $link) {
            if (($link['rel'] ?? '') === 'approve') { $approve = $link['href']; break; }
        }
        return [
            'id'           => $json['id'],
            'approve_link' => $approve,
            'status'       => $json['status'] ?? '',
        ];
    }

    /**
     * Captura el pago de una orden ya aprobada por el comprador.
     *
     * @param string $orderId ID de la orden de PayPal.
     * @return array ['id' (capture id), 'status', 'payer_email', 'amount']
     */
    function paypal_capture_order($orderId)
    {
        $token = paypal_token();
        [$http, $json] = paypal_request('POST', '/v2/checkout/orders/' . $orderId . '/capture', $token);
        if ($http >= 400) {
            $msg = $json['message'] ?? ('HTTP ' . $http);
            throw new RuntimeException('PayPal no pudo capturar el pago: ' . $msg);
        }
        $status = $json['status'] ?? '';
        if ($status !== 'COMPLETED') {
            throw new RuntimeException('La orden no está completada (estado: ' . $status . ').');
        }
        $cap = $json['purchase_units'][0]['payments']['captures'][0] ?? [];
        return [
            'id'          => $cap['id'] ?? ($json['id'] ?? $orderId),
            'status'      => $status,
            'payer_email' => $json['payer']['email_address'] ?? '',
            'amount'      => $cap['amount']['value'] ?? '',
        ];
    }
}