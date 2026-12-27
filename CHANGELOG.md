# Changelog

## 0.1.0-beta.1

- Laravel service-provider auto-discovery, singleton client, facade and publishable server configuration.
- Laravel HTTP transport using the published PaySig PHP SDK's signing and payment-verification protocol.
- Explicit raw-body webhook verification and optional middleware; no automatically exposed routes or fulfilment.
- `paysig:doctor`, `paysig:checkout-create` and `paysig:checkout-status` commands.
- Stable order-key requirement, credential-safe output, bounded HTTPS responses, redirect refusal and webhook replay-age checks.
- MIT-licensed beta. Native merchant order deduplication and durable fulfilment remain application responsibilities.
