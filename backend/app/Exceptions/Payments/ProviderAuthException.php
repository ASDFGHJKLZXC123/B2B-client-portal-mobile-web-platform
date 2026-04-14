<?php

namespace App\Exceptions\Payments;

/** 401 / 403 from the provider — likely a bad or expired API key. Do not retry. */
class ProviderAuthException extends ProviderException {}
