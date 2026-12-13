<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Application\Extraction\ExtractionTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends requests as the screen does. The data lives in the same transaction, so it is rolled back too.
 */
abstract class ApiTestCase extends ExtractionTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::getContainer()->get('test.client');
        // A new kernel would open a new connection, which does not see the data of the test.
        $this->client->disableReboot();
    }

    /**
     * @param array<string, mixed>|null $body null for a request without a body
     */
    protected function api(string $method, string $path, ?array $body = null, int $status = 200): mixed
    {
        $json = null === $body ? null : json_encode([] === $body ? new \stdClass() : $body, \JSON_THROW_ON_ERROR);

        return self::read($this->send($method, $path, $json), $status);
    }

    protected function send(string $method, string $path, ?string $body, string $contentType = 'application/json'): Response
    {
        $this->client->request($method, '/api'.$path, server: null === $body ? [] : ['CONTENT_TYPE' => $contentType], content: $body);

        return $this->client->getResponse();
    }

    protected function upload(string $content, string $name = 'chat.json', int $status = 200): mixed
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'chat');
        file_put_contents($path, $content);
        $this->client->request('POST', '/api/imports', files: ['file' => new UploadedFile($path, $name, test: true)]);
        unlink($path);

        return self::read($this->client->getResponse(), $status);
    }

    /**
     * @param string|null $body what is left of the request when PHP did not read the file from it
     */
    protected function importWithoutFile(?string $body = null): mixed
    {
        $server = null === $body ? [] : ['CONTENT_TYPE' => 'multipart/form-data; boundary=x', 'CONTENT_LENGTH' => (string) \strlen($body)];
        $this->client->request('POST', '/api/imports', server: $server, content: $body);

        return self::read($this->client->getResponse(), 422);
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array{code: string, message: string, details: array<string, mixed>}
     */
    protected function refused(int $status, string $code, string $method, string $path, ?array $body = null): array
    {
        return self::assertRefusal($code, $this->api($method, $path, $body, $status));
    }

    /**
     * @return array{code: string, message: string, details: array<string, mixed>}
     */
    protected static function assertRefusal(string $code, mixed $answer): array
    {
        self::assertIsArray($answer);
        self::assertSame(['error'], array_keys($answer));
        $error = $answer['error'];
        self::assertSame(['code', 'message', 'details'], array_keys($error));
        self::assertSame($code, $error['code'], $error['message']);
        self::assertMatchesRegularExpression('/\p{Cyrillic}/u', $error['message'], 'The engineer reads Ukrainian.');
        self::assertDoesNotMatchRegularExpression('/This value|should be|App\\\\/', $error['message']);

        return $error;
    }

    /**
     * @param array<int, string> $lines quantities by the numbers of the estimate lines
     */
    protected function composeAct(array $lines): int
    {
        $requested = [];
        foreach ($lines as $line => $qty) {
            $requested[] = ['line_id' => $this->lineId($line), 'qty' => $qty];
        }

        return $this->api('POST', '/acts', ['date_from' => '2026-11-30', 'date_to' => '2026-12-07', 'lines' => $requested], 201)['id'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function estimateLine(int $lineNo): array
    {
        return array_column($this->api('GET', '/estimate')['lines'], null, 'line_no')[$lineNo];
    }

    /**
     * @return array<string, mixed>
     */
    protected function shownMessage(string $externalId): array
    {
        return array_column($this->api('GET', '/messages'), null, 'external_id')[$externalId];
    }

    /**
     * @return array<string, mixed>
     */
    protected function shownProposal(string $externalId, int $index = 0): array
    {
        return $this->shownMessage($externalId)['proposals'][$index];
    }

    protected static function taskFile(string $name): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 2).'/data/'.$name);
    }

    private static function read(Response $response, int $status): mixed
    {
        $content = (string) $response->getContent();
        self::assertSame($status, $response->getStatusCode(), $content);
        if (204 === $status) {
            self::assertSame('', $content);

            return null;
        }
        self::assertSame('application/json', $response->headers->get('Content-Type'));

        return json_decode($content, true, flags: \JSON_THROW_ON_ERROR);
    }
}
