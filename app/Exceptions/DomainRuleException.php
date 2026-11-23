<?php

namespace App\Exceptions;

use RuntimeException;

/** Pelanggaran aturan bisnis yang pesannya aman ditampilkan ke pengguna (mis. "ADMIN terakhir"). */
class DomainRuleException extends RuntimeException {}
