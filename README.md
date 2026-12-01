<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Anagrafica destinazioni (branch adv-logistica)

Nel pannello: **Impostazioni > Destinazioni**. La gestione segue i permessi del
modulo Viaggi, come le Piattaforme. Nel form Viaggi gli indirizzi salvati sono
suggeriti nel campo destinazione; resta possibile scrivere un indirizzo libero.
Le tappe vengono salvate come stringhe, nell'ordine inserito: modificare o
eliminare un'anagrafica non modifica i viaggi gia registrati.

### Installazione / aggiornamento

Eseguire nella directory del backend, dopo avere aggiornato il branch:

```bash
php artisan optimize:clear
php artisan filament:clear-cached-components
php artisan migrate --force
php artisan db:seed --class=DestinationSeeder --force
php artisan optimize
php artisan filament:cache-components
```

Il comando di seed indicato esegue **solo DestinationSeeder**. Non serve
rieseguire DatabaseSeeder o i seeder dei dati demo. Il seeder inserisce 36
destinazioni dalle foto di novembre 2026, elimina le sovrapposizioni fra foto
e usa una chiave sorgente stabile per preservare le successive correzioni.
Gli indirizzi poco leggibili o incompleti hanno `needs_review: true` e `notes`
con il dettaglio da confermare nel gestionale. Non sono stati verificati con
un servizio geografico; il calcolo mantiene gli stati `calculated`, `estimated`
e `unavailable` gia previsti.

### Contratto API per il frontend

Tutte le chiamate richiedono autenticazione Sanctum e onboarding completato.

- `GET /api/destinations`: array JSON completo, ordinato per nome.
- `GET /api/destinations?search=Roma`: ricerca per nome, comune o via; restituisce
  lo stesso array, senza paginazione. Nessun risultato restituisce `[]`.
- `POST /api/destinations`: disponibile per worker e admin, salva una nuova
  destinazione. Corpo: `name` (max 100), `city` (max 80), `address` (max 150).
  Tutti obbligatori. Risposta 201 con il record; 422 per dati non validi o
  indirizzo gia presente nello stesso comune. Le modifiche e le eliminazioni
  dell'anagrafica avvengono dal pannello.

Esempio di record restituito (oltre ai timestamp):

```json
{
  "id": 1,
  "name": "Roma 1",
  "city": "Roma",
  "address": "Via Diego Angeli 112",
  "full_address": "Via Diego Angeli 112, Roma, Italia",
  "label": "Roma 1 - Via Diego Angeli 112, Roma, Italia",
  "needs_review": false,
  "notes": null
}
```

Nel campo destinazioni usare un autocomplete che mostri `label` e selezioni
`full_address` come valore. Mantenere le tappe ordinate e l'inserimento libero.
Mostrare l'eventuale indicazione `needs_review` con le relative note. Per salvare
un nuovo preferito, raccogliere nome, comune e via/civico, chiamare il POST e
aggiungere `full_address` della risposta alle tappe.

Gli endpoint esistenti `POST /api/trips/calculate-distance`, `POST /api/trips`
e `PUT /api/trips/{id}` continuano a ricevere **`destinations: string[]`**:

```json
{
  "platform_id": 1,
  "destinations": ["Via Diego Angeli 112, Roma, Italia", "Via Ovidio 45, Pomezia, Italia"]
}
```

Questo e il corpo minimo dell'anteprima; creazione e modifica richiedono anche
i rispettivi campi viaggio gia previsti. Inviare gli indirizzi, non gli ID o le
etichette. I viaggi precedenti con testo libero rimangono modificabili.
