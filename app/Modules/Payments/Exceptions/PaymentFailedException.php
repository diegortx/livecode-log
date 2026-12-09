<?php

namespace App\Modules\Payments\Exceptions;

use RuntimeException;

/** Gateway respondeu com erro explícito: o pagamento NÃO foi feito. Retentável. */
class PaymentFailedException extends RuntimeException {}
