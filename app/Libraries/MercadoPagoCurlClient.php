<?php

namespace App\Libraries;

use MercadoPago\Net\CurlRequest;

/**
 * Transporte cURL para Mercado Pago que inyecta el bundle CA local (writable/cacert.pem)
 * cuando PHP en Windows no tiene configurado curl.cainfo ni openssl.cafile.
 */
class MercadoPagoCurlClient extends CurlRequest
{
    public function setOptionArray(array $value): void
    {
        $caBundle = WRITEPATH . 'cacert.pem';
        if (
            empty(ini_get('curl.cainfo'))
            && empty(ini_get('openssl.cafile'))
            && !isset($value[CURLOPT_CAINFO])
            && is_file($caBundle)
        ) {
            $value[CURLOPT_CAINFO] = $caBundle;
        }

        parent::setOptionArray($value);
    }
}
