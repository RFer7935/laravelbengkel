<?php

namespace App\Exceptions;

/** K103b: dokumen stok ditolak. $rows = baris yang bermasalah [['row' => indeks 0, 'product' => nama, 'message' => ...]]. */
class StockDocumentException extends \RuntimeException
{
    public function __construct(string $message, public array $rows = [])
    {
        parent::__construct($message);
    }
}
