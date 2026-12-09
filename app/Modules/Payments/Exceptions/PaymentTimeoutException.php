<?php

namespace App\Modules\Payments\Exceptions;

use RuntimeException;

/** Gateway não respondeu a tempo: o pagamento PODE ter sido feito. Resultado ambíguo. */
class PaymentTimeoutException extends RuntimeException {}
