<?php

namespace App\Exceptions;

use InvalidArgumentException;

/**
 * Exception khusus untuk error jurnal/akuntansi.
 * Dipakai untuk membedakan error jurnal dari error lain secara type-safe,
 * sehingga controller bisa menangkapnya tanpa bergantung pada analisis pesan.
 */
class JournalException extends InvalidArgumentException
{
    //
}