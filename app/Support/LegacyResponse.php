<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\Response;

final class LegacyResponse
{
    private array $headers = [];
    private int $statusCode = 200;

    public function setStatusCode(int $status): self
    {
        $this->statusCode = $status;
        return $this;
    }

    public function setHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function setJSON(mixed $data, ?int $status = null): Response
    {
        $finalStatus = $status ?? $this->statusCode;
        $response = response()->json($data, $finalStatus, $this->headers);
        $this->headers = [];
        $this->statusCode = 200;
        return $response;
    }

    public function setBody(string $body, ?int $status = null): Response
    {
        $finalStatus = $status ?? $this->statusCode;
        $response = response($body, $finalStatus, $this->headers);
        $this->headers = [];
        $this->statusCode = 200;
        return $response;
    }

    public function download(string $path, mixed $name = null): LegacyDownloadResponse
    {
        return new LegacyDownloadResponse($path, $this->headers);
    }
}

final class LegacyDownloadResponse
{
    public function __construct(private readonly string $path, private readonly array $headers = [])
    {
    }

    public function setFileName(string $name): Response
    {
        return response()->download($this->path, $name, $this->headers);
    }
}
