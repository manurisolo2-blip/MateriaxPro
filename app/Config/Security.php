<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Security extends BaseConfig
{

    public string $csrfProtection = 'cookie';

    public bool $tokenRandomize = true;

    public string $tokenName = 'mx_csrf_token';

    public string $headerName = 'X-CSRF-TOKEN';

    public string $cookieName = 'mx_csrf_cookie';

    public int $expires = 7200;

    public bool $regenerate = false;

    public bool $redirect = (ENVIRONMENT === 'production');
}
