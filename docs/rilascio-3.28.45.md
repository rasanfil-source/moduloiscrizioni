# Rilascio 3.28.45

## Correzioni dell’audit

- Restringe agli iscritti `CONFIRMED` e `PENDING_PAYMENT` l’invito agli eventi simili preparato direttamente dalla lista iscritti. Gli stati `WAITLISTED` e `WAITLIST_OFFERED` restano esclusi, in coerenza con la selezione del portale.
- Aggiunge un controllo di regressione sul filtro del ramo diretto `invite_from_event`.
