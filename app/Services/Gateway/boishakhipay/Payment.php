<?php

namespace App\Services\Gateway\boishakhipay;

use Exception;
use Facades\App\Services\BasicService;

class Payment
{
    /**
     * Create a BoishakhiPay payment and return the redirect to the checkout page.
     */
    public static function prepareData($deposit, $gateway)
    {
        $params = $gateway->parameters;

        throw_if(
            empty($params->api_key ?? '') || empty($params->api_url ?? ''),
            'Unable to process with BoishakhiPay. Please set the API key and API URL.'
        );

        $requestData = [
            'full_name'    => !empty(optional($deposit->user)->username) ? optional($deposit->user)->username : 'John Doe',
            'email'        => !empty(optional($deposit->user)->email) ? optional($deposit->user)->email : 'john@example.com',
            'amount'       => round($deposit->payable_amount, 2),
            'metadata'     => [
                'trx_id' => $deposit->trx_id,
            ],
            'redirect_url' => route('ipn', [$gateway->code, $deposit->trx_id]),
            'cancel_url'   => route('failed'),
            'webhook_url'  => route('ipn', [$gateway->code, $deposit->trx_id]),
        ];

        try {
            $send['redirect']     = true;
            $send['redirect_url'] = self::initPayment($requestData, $params);
        } catch (\Exception $e) {
            $send['error']   = true;
            $send['message'] = $e->getMessage();
        }

        return json_encode($send);
    }

    /**
     * Webhook (POST, X-API-KEY header) and customer return (GET ?invoice_id=...).
     * The payment is always re-verified with BoishakhiPay before the deposit is approved.
     */
    public static function ipn($request, $gateway, $deposit = null, $trx = null, $type = null)
    {
        $params = $gateway->parameters;

        try {
            // Webhook calls must carry the brand API key.
            if ($request->isMethod('post')) {
                $received = (string) $request->header('X-API-KEY');
                if ($received === '' || !hash_equals((string) $params->api_key, $received)) {
                    return self::failed('Invalid API key.');
                }
            }

            $invoiceId = (string) $request->input('invoice_id');
            if ($invoiceId === '' || !$deposit) {
                return self::failed('Invalid request.');
            }

            $response = self::verifyPayment($invoiceId, $params);

            $status = strtoupper((string) ($response['payment_status'] ?? ''));
            $metaTrx = $response['metadata']['trx_id'] ?? null;

            // The verified payment must belong to this deposit.
            if ($metaTrx === null || (string) $metaTrx !== (string) $deposit->trx_id) {
                return self::failed('Transaction mismatch.');
            }

            if ($status === 'COMPLETED') {
                // BoishakhiPay may add 0.01 - 0.99 to the amount, never less.
                if ((float) ($response['amount'] ?? 0) + 0.01 < round($deposit->payable_amount, 2)) {
                    return self::failed('Amount mismatch.');
                }

                BasicService::preparePaymentUpgradation($deposit);

                return [
                    'status'   => 'success',
                    'msg'      => 'Transaction was successful.',
                    'redirect' => route('success'),
                ];
            }
        } catch (\Throwable $e) {
            return self::failed($e->getMessage());
        }

        return self::failed('Payment was not completed.');
    }

    private static function failed($msg)
    {
        return [
            'status'   => 'error',
            'msg'      => $msg,
            'redirect' => route('failed'),
        ];
    }

    /** Normalise the configured URL to the API base, e.g. https://boishakhipay.com/api/v1 */
    private static function baseUrl($params)
    {
        $url = rtrim(trim((string) $params->api_url), '/');
        return preg_replace('#/(create|verify)$#', '', $url);
    }

    private static function call($endpoint, array $payload, $params)
    {
        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL            => self::baseUrl($params) . '/' . $endpoint,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => [
                'X-API-KEY: ' . trim($params->api_key),
                'accept: application/json',
                'content-type: application/json',
            ],
        ]);

        $response = curl_exec($curl);
        $err      = curl_error($curl);
        curl_close($curl);

        if ($err) {
            throw new Exception('cURL Error #:' . $err);
        }

        $result = json_decode($response, true);
        if (!is_array($result)) {
            throw new Exception('Invalid response from BoishakhiPay.');
        }

        return $result;
    }

    public static function initPayment($requestData, $params)
    {
        $result = self::call('create', $requestData, $params);

        if (!empty($result['status']) && !empty($result['payment_url'])) {
            return $result['payment_url'];
        }

        throw new Exception($result['message'] ?? 'Please recheck configurations');
    }

    public static function verifyPayment($invoiceId, $params)
    {
        return self::call('verify', ['invoice_id' => $invoiceId], $params);
    }
}
