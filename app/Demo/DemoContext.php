<?php

namespace App\Demo;

use App\Models\User;
use Carbon\Carbon;
use Faker\Factory as FakerFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Shared runtime context for the demo-data generator.
 *
 * Holds:
 *  - the frozen run-date (Carbon::setTestNow is driven by the command)
 *  - seeded RNG (mt_srand) + seeded Faker id_ID
 *  - an id registry: every created model id collected as [$type][] = $id
 *  - an HTTP request helper that dispatches through the real kernel with
 *    a legitimate authenticated session + CSRF token.
 */
class DemoContext
{
    public int $seed;

    /** @var \Faker\Generator */
    public $faker;

    public Carbon $date;

    public string $scale = 'large';

    /** model_type => [id, id, ...] */
    public array $ids = [];

    /** @var \Illuminate\Session\Store */
    private $session;

    private string $csrfToken;

    /** username mapped from short role name */
    private const ROLE_USER = [
        'admin'        => 'admin_bengkel',
        'super_admin'  => 'admin_bengkel',
        'kasir'        => 'kasir_bengkel',
        'gudang'       => 'gudang_bengkel',
        'pegawai'      => 'pegawai_bengkel',
    ];

    public function __construct(int $seed = 20260701)
    {
        $this->seed = $seed;
        mt_srand($seed);

        $this->faker = FakerFactory::create('id_ID');
        $this->faker->seed($seed);

        // Initialise a session store + CSRF token outside of a request
        // so the kernel sees an authenticated session + valid CSRF.
        $this->session   = app('session')->driver();
        $this->session->start();
        $this->csrfToken = $this->session->token();
    }

    /**
     * Authenticate as the user for the given role (or username).
     * Returns $this for chaining: $ctx->as('gudang')->post('/api/warehouse/receiving', ...).
     */
    public function as(string $role): static
    {
        $username = self::ROLE_USER[$role] ?? $role;

        $user = User::where('username', $username)->firstOrFail();

        Auth::login($user);
        $this->session->save();

        // Auth::login() may migrate/regenerate the session id; re-read token and id.
        $this->csrfToken = $this->session->token();

        return $this;
    }

    public function get(string $path, array $query = []): array
    {
        return $this->dispatch('GET', $path, $query);
    }

    public function post(string $path, array $payload = []): array
    {
        return $this->dispatch('POST', $path, $payload);
    }

    public function put(string $path, array $payload = []): array
    {
        return $this->dispatch('PUT', $path, $payload);
    }

    /**
     * Get the current session cookie name (e.g., 'laravel_session').
     * Required for CSRF verification to find the session in real HTTP requests.
     */
    public function getSessionCookieName(): string
    {
        return $this->session->getName();
    }

    /**
     * Get the current session ID (used as cookie value).
     */
    public function getSessionCookieValue(): string
    {
        return $this->session->getId();
    }

    /**
     * Re-freeze the clock to a specific time TODAY (keeping current date).
     * Allows each transaction to have its own realistic timestamp.
     */
    public function at(string $time): static
    {
        if ($this->date) {
            $this->date = $this->date->copy()->setTimeFromTimeString($time);
        }
        Carbon::setTestNow($this->date);
        $this->csrfToken = $this->session->token();
        return $this;
    }

    /**
     * Dispatch an internal HTTP request through the real kernel.
     * JSON, authenticated, legitimate CSRF, throws on non-2xx.
     *
     * NOTE: Session cookie MUST be set in the request for CSRF/VerifyCsrfToken
     * to work in a real (non-phpunit) environment. Under phpunit, CSRF is
     * disabled, but in CLI/artisan context the cookie is required for the
     * session middleware to locate the correct session store.
     */
    private function dispatch(string $method, string $path, array $payload = []): array
    {
        $url = '/api' . $path;

        $isGet = in_array($method, ['GET', 'HEAD']);

        $parameters = $isGet ? $payload : [];
        $content    = $isGet ? null : json_encode($payload);

        $request = Request::create($url, $method, $parameters, [], [], [], $content);

        $request->headers->set('Accept', 'application/json');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $request->headers->set('X-CSRF-TOKEN', $this->csrfToken);

        if (! $isGet) {
            $request->headers->set('Content-Type', 'application/json');
        }

        // Set session cookie in request cookies — critical for CSRF verification.
        // Must be encrypted + prefixed so EncryptCookies middleware accepts it.
        $name = $this->session->getName();
        $request->cookies->set($name, app('encrypter')->encrypt(\Illuminate\Cookie\CookieValuePrefix::create($name, app('encrypter')->getKey()) . $this->session->getId(), false));

        // Attach the authenticated session for middleware to use.
        $request->setLaravelSession($this->session);

        $kernel   = app('Illuminate\Contracts\Http\Kernel');
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        // Session may have been regenerated during the request; refresh CSRF.
        $this->csrfToken = $this->session->token();

        if (! $response->isSuccessful()) {
            throw new \RuntimeException(
                "DemoContext: {$method} {$url} → HTTP {$response->status()}\n"
                . 'Payload: ' . json_encode($payload, JSON_PRETTY_PRINT) . "\n"
                . 'Body: ' . $response->getContent()
            );
        }

        return json_decode($response->getContent(), true) ?? [];
    }

    public function registerId(string $type, int $id): void
    {
        $this->ids[$type][] = $id;
    }

    /** @return int a random id from the registry */
    public function randomId(string $type): int
    {
        $ids = $this->ids[$type] ?? [];
        if (empty($ids)) {
            throw new \RuntimeException("No ids registered for type '{$type}'.");
        }
        return $ids[mt_rand(0, count($ids) - 1)];
    }

    public function idCount(string $type): int
    {
        return count($this->ids[$type] ?? []);
    }

    public function csrfToken(): string
    {
        return $this->csrfToken;
    }
}
