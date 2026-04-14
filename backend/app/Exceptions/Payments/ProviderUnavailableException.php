<?php

namespace App\Exceptions\Payments;

/** 5xx responses, connection timeouts, DNS failures. Jobs should retry. */
class ProviderUnavailableException extends ProviderException {}
