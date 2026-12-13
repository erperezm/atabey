<?php

namespace App\Printing;

/** The paper of a printer: the 80 mm thermal ticket or the full letter page (ATB-13.16). */
enum PrintFormat: string
{
    case Ticket = 'ticket';
    case Letter = 'letter';
}
