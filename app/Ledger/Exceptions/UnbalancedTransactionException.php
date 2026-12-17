<?php

namespace App\Ledger\Exceptions;

/** A soma de débitos e créditos (por moeda) não é zero. */
class UnbalancedTransactionException extends InvalidLedgerTransactionException {}
