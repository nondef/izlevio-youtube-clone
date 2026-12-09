<?php

namespace Tests\Fakes;

/**
 * Predis istemcisinin executeRaw'ı gibi davranır: Redis'in hata yanıtlarını fırlatmaz,
 * metin olarak döner ve $error'u işaretler. Gönderilen komutları kaydeder.
 */
class FakeRedisClient
{
    /** @var array<int, array<int, string>> gönderilen komutlar */
    public array $commands = [];

    /**
     * @param  array<string, mixed>  $replies  komut adı => yanıt
     * @param  array<string, string>  $errors  komut adı => Redis hata yanıtı
     */
    public function __construct(public array $replies = [], public array $errors = []) {}

    public function executeRaw(array $arguments, &$error = null): mixed
    {
        $this->commands[] = $arguments;
        $command = strtoupper($arguments[0]);

        if (isset($this->errors[$command])) {
            $error = true;

            return $this->errors[$command];
        }

        $error = false;

        return $this->replies[$command] ?? null;
    }
}
