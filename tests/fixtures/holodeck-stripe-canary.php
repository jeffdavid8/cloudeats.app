<?php

namespace Stripe {
    if (getenv('HOLODECK_INSTANCE') !== '1' || getenv('HOLODECK_TEST_STRIPE_CANARY') !== '1') {
        throw new \RuntimeException('The Stripe canary is restricted to the Holodeck test probe.');
    }
    $marker = getenv('HOLODECK_TEST_STRIPE_MARKER');
    if (!is_string($marker) || !preg_match('#^/run/holodeck/storage/http-probe-sessions/[a-f0-9]{32}\.stripe$#D', $marker)) {
        throw new \RuntimeException('Invalid Stripe canary marker path.');
    }
    if (file_put_contents($marker . '.ready', "ready\n", LOCK_EX) === false) {
        throw new \RuntimeException('Unable to verify Stripe canary initialization.');
    }

    final class Canary
    {
        public static function record(string $method): void
        {
            $path = getenv('HOLODECK_TEST_STRIPE_MARKER');
            if (file_put_contents($path, $method . "\n", FILE_APPEND | LOCK_EX) === false) {
                throw new \RuntimeException('Unable to record the Stripe canary call.');
            }
        }
    }

    final class Stripe
    {
        public static function setApiKey($key): void
        {
            Canary::record('setApiKey');
        }
    }

    final class PaymentIntent
    {
        public string $status = 'requires_capture';

        public static function retrieve($id): self
        {
            Canary::record('retrieve');
            return new self();
        }

        public function capture(): never
        {
            Canary::record('capture');
            throw new \RuntimeException('Test Stripe canary rejected capture.');
        }
    }
}
