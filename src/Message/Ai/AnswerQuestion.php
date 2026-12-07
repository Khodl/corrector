<?php

namespace App\Message\Ai;

use Symfony\Component\Uid\Uuid;

/**
 * Ask the provider to answer a saved question (handled by a Messenger worker).
 */
final readonly class AnswerQuestion
{
    public function __construct(public Uuid $questionId)
    {
    }
}
