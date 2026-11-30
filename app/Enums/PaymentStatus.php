<?php

namespace App\Enums;

enum PaymentStatus: string
{
    /** Criado, ainda não enviado ao gateway. */
    case Pending = 'pending';

    /** Um processo reservou o pagamento e está chamando o gateway. */
    case Processing = 'processing';

    case Paid = 'paid';

    /** Gateway falhou; será tentado de novo (payments:retry). */
    case Failed = 'failed';
}
