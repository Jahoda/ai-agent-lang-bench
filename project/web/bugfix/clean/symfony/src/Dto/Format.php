<?php

namespace App\Dto;

/**
 * Formats of the input values. The "D" modifier makes "$" reject a trailing newline.
 */
final class Format
{
    public const string EMAIL = '/^[^@\s]+@[^@\s]+\.[^@\s]+$/D';
    public const string NAME = '/^[a-z][a-z0-9_-]{0,31}$/D';
    public const string CURRENCY = '/^[A-Z]{3}$/D';
    public const string MONTH = '/^[0-9]{4}-(0[1-9]|1[0-2])$/D';
    // Amounts are limited to 15 integer digits so that cents fit in 64 bits.
    public const string AMOUNT = '/^-?0*[0-9]{1,15}(\.[0-9]{1,2})?$/D';
    public const string ZERO_AMOUNT = '/^-?0+(\.0+)?$/D';
    public const string NOT_POSITIVE_AMOUNT = '/^(-.*|0+(\.0+)?)$/D';
    // Rates are limited to 12 integer digits so that millionths fit in 64 bits.
    public const string RATE = '/^0*[0-9]{1,12}(\.[0-9]{1,6})?$/D';
    public const string ZERO_RATE = '/^0+(\.0+)?$/D';
    public const string POSITIVE_INTEGER = '/^[1-9][0-9]*$/D';
    public const string PER_PAGE = '/^([1-9][0-9]?|100)$/D';
}
