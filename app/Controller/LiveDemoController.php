<?php

declare(strict_types=1);

namespace App\Controller;

use App\Live\StarterCounter;
use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Live\{LiveServiceProvider, Snapshot};
use MonkeysLegion\Live\Template\CspNonce;
use MonkeysLegion\Mlc\Config;
use MonkeysLegion\Router\Attributes\Route;
use MonkeysLegion\Session\Contracts\SessionInterface;
use MonkeysLegion\Template\Renderer;
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\RequestHandlerInterface;

/** Standalone starter example; this endpoint only accepts the example component. */
final readonly class LiveDemoController implements RequestHandlerInterface
{
    private LiveServiceProvider $live;
    private string $appKey;

    public function __construct(private Renderer $renderer, Config $config)
    {
        $this->appKey = $config->getString('app.key', '') ?? '';
        if ($this->appKey === '') {
            throw new \LogicException('The Live example requires an application key.');
        }
        $this->live = new LiveServiceProvider($this->appKey);
    }

    #[Route('GET', '/live-demo', name: 'starter.live.demo')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $session = $request->getAttribute('session');
        if (!$session instanceof SessionInterface || !$session->isStarted) {
            return $this->handle($request);
        }

        $nonce = CspNonce::fromRequest($request);
        $directives = $this->live->getDirectiveProvider();

        return Response::html($this->renderer->render('live-demo', [
            'component' => $this->renderCounter(),
            'liveStyles' => $directives->renderStyles($nonce),
            'nonce' => $nonce,
            'csrf' => $session->token(),
        ]))->withHeader('Cache-Control', 'private, no-store');
    }

    private function renderCounter(): string
    {
        $counter = new StarterCounter();
        $metadata = $this->live->getRegistry()->resolve(StarterCounter::class);
        $counter->setMetadata($metadata);
        $counter->mount();
        // Encode the snapshot as a template attribute rather than through a regex replacement.
        $snapshot = Snapshot::fromComponent($counter, $metadata, $this->live->getSerializer());
        $snapshot->sign($this->appKey);

        return $this->renderer->render('live-counter', [
            'id' => $counter->getId(),
            'snapshot' => $snapshot->toJson(),
            'counter' => $counter->content(),
        ]);
    }

    #[Route('POST', '/_live', name: 'starter.live.action')]
    public function action(ServerRequestInterface $request): ResponseInterface
    {
        $session = $request->getAttribute('session');
        $token = $request->getHeaderLine('X-CSRF-Token');
        if (!$session instanceof SessionInterface || !$session->isStarted || $token === '' || !hash_equals($session->token(), $token)) {
            return Response::json(['error' => 'Session CSRF token required.'], 419);
        }

        $stream = $request->getBody();
        if (($stream->getSize() ?? 0) > 8192) {
            return Response::json(['error' => 'Live request is too large.'], 413);
        }
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            $raw = $stream->read(8193);
            if (strlen($raw) > 8192) {
                return Response::json(['error' => 'Live request is too large.'], 413);
            }
            $body = json_decode($raw, true, 16);
        }
        // Limit the public workbench to one allowed counter action per round trip.
        if (!is_array($body) || ($body['component'] ?? null) !== StarterCounter::class
            || !is_string($body['id'] ?? null) || !is_string($body['checksum'] ?? null)
            || !is_array($body['state'] ?? null) || !is_array($body['meta'] ?? null)
            || ($body['updates'] ?? null) !== []
            || !in_array($body['calls'] ?? null, [
                [['method' => 'increment', 'args' => []]],
                [['method' => 'increment', 'args' => [5]]],
                [['method' => 'reset', 'args' => []]],
            ], true)) {
            return Response::json(['error' => 'Invalid counter request.'], 422);
        }

        return $this->live->getMiddleware()->process($request->withParsedBody($body), $this)
            ->withHeader('Cache-Control', 'private, no-store');
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return Response::json(['error' => 'The Live example is unavailable.'], 503)
            ->withHeader('Cache-Control', 'private, no-store');
    }
}
