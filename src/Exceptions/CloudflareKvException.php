<?php

namespace AlternativeAirlines\CloudflareKv\Exceptions;

use Exception;
use Illuminate\Http\Client\Response;
use Throwable;

class CloudflareKvException extends Exception
{
    protected ?Response $response;

    public function __construct(string $message, ?Response $response = null, int $code = 0, ?Throwable $previous = null)
    {
        $this->response = $response;

        if ($response) {
            $responseData = $response->json();
            /** @var array<int, array{message?: string}> $errorMessages */
            $errorMessages = is_array($responseData) ? ($responseData['errors'] ?? []) : [];
            $errorMessage = collect($errorMessages)->pluck('message')->join(', ');
            $message = $errorMessage ?: $message;
        }

        parent::__construct($message, $code, $previous);
    }

    public function getResponse(): ?Response
    {
        return $this->response;
    }

    public static function fromResponse(Response $response, string $defaultMessage): self
    {
        return new self($defaultMessage, $response, $response->status());
    }
}
