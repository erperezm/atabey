<?php

namespace App\Projects;

/**
 * How the suggested sale price is derived from cost (ATB-2.6).
 *
 * Margin is a share of the price (price = cost / (1 - p)); markup is added on top of cost
 * (price = cost * (1 + p)). The two give different prices for the same percentage.
 */
enum ProfitMethod: string
{
    case Margin = 'margin';
    case Markup = 'markup';
}
