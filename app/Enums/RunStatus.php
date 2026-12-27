<?php

namespace App\Enums;

enum RunStatus: string
{
    case Running = 'running';
    case Waiting = 'waiting';
    case AwaitingAnswer = 'awaiting_answer';
    case Retrying = 'retrying';
    /** Needs the seller: a company to connect, a key to correct or a city to recognise. */
    case Blocked = 'blocked';
    case Failed = 'failed';
    case Done = 'done';
    case Stopped = 'stopped';

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Running, self::Waiting, self::AwaitingAnswer, self::Retrying, self::Blocked, self::Failed];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }
}
