<?php

namespace App\Projects;

/** How batch or container expenses are spread over its lines by default (ATB-2.6). */
enum ProrationMethod: string
{
    case Quantity = 'quantity';
    case Value = 'value';
    case Weight = 'weight';
    case Manual = 'manual';
}
