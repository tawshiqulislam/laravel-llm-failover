<?php

namespace TawshiqulIslam\LlmFailover\Tests\StaticAnalysis;

use Illuminate\Database\Eloquent\Model;
use TawshiqulIslam\LlmFailover\Traits\HasChronologicalHistory;

/**
 * Gives PHPStan a concrete Eloquent model context in which to analyse the
 * package's consumer-facing history trait.
 */
final class HistoryModel extends Model
{
    use HasChronologicalHistory;
}
