<?php

namespace Tests;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Passwords the faked Have I Been Pwned range API reports as breached.
     *
     * @var list<string>
     */
    protected array $breachedPasswords = [];

    /**
     * The suite never touches the network: any unfaked HTTP request fails the test,
     * and the HIBP range API (Password::uncompromised()) answers from $breachedPasswords.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake([
            'api.pwnedpasswords.com/range/*' => fn (Request $request): PromiseInterface => Http::response($this->pwnedPasswordsRange($request)),
        ]);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * The k-anonymity response body: "SUFFIX:COUNT" lines for the breached passwords whose SHA-1 starts with the requested prefix.
     */
    private function pwnedPasswordsRange(Request $request): string
    {
        $prefix = strtoupper(substr($request->url(), -5));
        $lines = [];
        foreach ($this->breachedPasswords as $password) {
            $hash = strtoupper(sha1($password));
            if (str_starts_with($hash, $prefix)) {
                $lines[] = substr($hash, 5).':42';
            }
        }

        return implode("\n", $lines);
    }
}
