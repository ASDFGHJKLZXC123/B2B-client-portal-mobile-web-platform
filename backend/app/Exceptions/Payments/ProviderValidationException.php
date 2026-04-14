<?php

namespace App\Exceptions\Payments;

/** 422 Unprocessable Entity — the request was well-formed but logically invalid. Do not retry. */
class ProviderValidationException extends ProviderException {}
