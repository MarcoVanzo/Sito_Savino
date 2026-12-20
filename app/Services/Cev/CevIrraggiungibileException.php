<?php

namespace App\Services\Cev;

/**
 * Il portale della CEV è giù: risponde 5xx o non risponde affatto.
 *
 * Distinta dagli altri errori perché di solito passa da sola al giro dopo:
 * `cev:sync` avvisa solo se dura (vedi GuastiDelPortaleCev).
 */
class CevIrraggiungibileException extends CevException {}
