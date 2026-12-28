<?php

namespace App\Couriers;

use App\Exceptions\NoAnswer;
use App\Exceptions\RateLimited;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** A real company reached over the internet. What is the same for all of them: how long to wait, and what a silence proves. */
abstract class OnlineConnector extends Connector
{
    /**
     * @param  array<string, mixed>  $data
     *
     * @throws RateLimited|NoAnswer
     */
    protected function send(PendingRequest $http, string $method, string $path, array $data = []): Response
    {
        try {
            $answer = $http->acceptJson()->asJson()->withoutRedirecting()->connectTimeout(5)->timeout(20)->$method($path, ...($data === [] ? [] : [$data]));
        } catch (ConnectionException) {
            // Its message may contain the address: never passed on.
            throw new NoAnswer;
        }
        if ($answer->status() === 429) {
            throw new RateLimited;
        }
        if ($answer->serverError() || $answer->redirect()) {
            throw new NoAnswer;
        }

        return $answer;
    }

    /** @return array<mixed> what a successful answer contains */
    protected function data(Response $answer): array
    {
        $data = $answer->json('data');
        if (! $answer->successful() || $answer->json('success') !== true || ! is_array($data)) {
            throw new NoAnswer;
        }

        return $data;
    }

    protected function text(mixed $value): string
    {
        return is_string($value) && trim($value) !== '' ? $value : throw new NoAnswer;
    }

    /** 0600000000, as written in Morocco. */
    protected function localPhone(string $phone): string
    {
        return (string) preg_replace('/^\+212/', '0', $phone);
    }
}
