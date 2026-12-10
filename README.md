# Imager

Signed-in users generate images with [Pixelforge](https://pixelforge.promptedit.dev/docs). They see a price estimate before submitting and pay from prepaid credits: Pixelforge's cost plus a 25% markup. Failed generations are free. An admin account sees a spend and profit report that is checked against Pixelforge's own usage figures.

Built with Laravel 13, Inertia and Vue 3.

## Requirements

- 64-bit PHP 8.3 or newer, with the `bcmath` extension. Money is stored as integer nano units, which overflow on 32-bit PHP. On Wasmer, the `Anybuild` file in the project root sets `php_architecture = "64-bit"`, because the builder picks 32-bit PHP otherwise.
- Composer
- Node.js 22 and pnpm 10
- A Pixelforge API key and webhook signing secret

SQLite is the default database. Any database Laravel supports will work.

## Setup

1. Install dependencies, create `.env`, generate the app key, run the migrations and build the frontend:

    ```bash
    composer setup
    ```

    If you use SQLite and `database/database.sqlite` doesn't exist yet, create it first with `touch database/database.sqlite`.

2. Add your Pixelforge credentials to `.env`:

    ```dotenv
    PIXEL_FORGE_URL=https://pixelforge.promptedit.dev/v1
    PIXEL_FORGE_KEY=your-api-key
    PIXEL_FORGE_SECRET_KEY=your-webhook-signing-secret
    ```

3. Set the admin account (see [Admin account](#admin-account)), then seed the database:

    ```bash
    php artisan db:seed
    ```

4. Start the app:

    ```bash
    composer dev
    ```

    This runs the web server, a queue worker, the log viewer and Vite together. The scheduler is not included, so start it in a second terminal:

    ```bash
    php artisan schedule:work
    ```

The app is now at `http://localhost:8000`.

### Background work

The app depends on both of these processes:

- **Queue worker.** It processes webhooks and downloads finished images into private storage. `QUEUE_CONNECTION=database` is the default.
- **Scheduler.** Every minute, `generations:sync` asks Pixelforge about generations that have gone quiet, in case a webhook was missed. It also downloads finished images that haven't been stored yet.

In production, run `php artisan queue:work` under a process manager such as Supervisor. Run the scheduler from cron:

```cron
* * * * * cd /path/to/imager && php artisan schedule:run >> /dev/null 2>&1
```

On Wasmer there is no long-running process, so `app.yaml` registers both as cron jobs instead. Every 5 minutes, `process-laravel-queue` runs `queue:work --stop-when-empty` and `sync-generations` runs `generations:sync`.

### Webhooks

In the Pixelforge dashboard, set the webhook URL to:

```
https://your-domain/webhook/pixel-forge
```

Every request's signature is checked against `PIXEL_FORGE_SECRET_KEY`, and each event is only processed once. For local development, expose port 8000 with a tunnel (for example ngrok or Cloudflare Tunnel) and register the tunnel URL. Without webhooks, statuses still update through the scheduler, which checks generations that have been quiet for a minute, just more slowly. The pages never call Pixelforge themselves: while a generation is in flight they re-read its record every few seconds, so a webhook's update shows up without a refresh.

### Other settings

| Variable                               | Default | Purpose                                                                                |
| -------------------------------------- | ------- | -------------------------------------------------------------------------------------- |
| `PRICE_MARKUP_BPS`                     | `2500`  | Markup on Pixelforge's cost, in basis points (2500 = 25%)                              |
| `MEDIA_TEMPORARY_URL_DEFAULT_LIFETIME` | `60`    | Minutes a signed image link stays valid                                                |
| `INERTIA_SSR_ENABLED`                  | `true`  | Server-side rendering (needs `pnpm run build:ssr` and `php artisan inertia:start-ssr`) |

Images are stored on the private `local` disk and served through signed links that expire, so `php artisan storage:link` is not needed.

`MEDIA_DISK` picks the disk. In production on Wasmer, set `MEDIA_DISK=wasmer`, because the app's own files don't survive a redeploy. That stores images on a Wasmer volume through its S3-compatible endpoint, using the `wasmer` disk in `config/filesystems.php`. It needs these settings:

- `WASMER_ENDPOINT`, `WASMER_ACCESS_KEY` and `WASMER_SECRET_KEY`, from `wasmer app volume credentials`.
- `WASMER_BUCKET`, which is the single bucket the volume lists (a UUID), not the mount path.

Images stay private there too and are shown through presigned links that expire.

## Admin account

Users have a `role`: `regular` (the default) or `admin`. Admins can look at everything but can't generate images. They get the spend report at `/admin/report`, where logging in takes them, and every user's generations at `/admin/generations`. That page has search, a status filter, and each image's owner, provider cost, profit and token usage. They also get the admin console and the log viewer. The pages for generating, retrying, user history and credits redirect admins to the report, though their own account settings stay available.

### Seeding the admin

`AdminSeeder` creates the admin from these `.env` values:

```dotenv
ADMIN_NAME=Admin
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=
```

`php artisan db:seed` runs it as part of `DatabaseSeeder`. To run it on its own:

```bash
php artisan db:seed --class=AdminSeeder
```

What it does:

- **No user has that email:** it creates the user with the `admin` role and a verified email address.
- **`ADMIN_PASSWORD` is empty:** it generates a random password and prints it once. Copy it straight away, because it isn't stored anywhere you can read it back.
- **A user with that email already exists:** it gives them the `admin` role and changes nothing else. `ADMIN_PASSWORD` is only used when the account is created, so it never overwrites an existing password.
- **That user is already an admin:** it does nothing, so it's safe to run on every deploy.

You can run it again safely. It never creates a second account.

In production, set `ADMIN_EMAIL` to a real address and either set a strong `ADMIN_PASSWORD` or use the generated one. The seeder doesn't stop you from keeping the default `admin@example.com`.

### Seeding a test user

There is no sign-up, so `TestUserSeeder` creates a ready-to-use regular account for trying the app:

```dotenv
TEST_USER_NAME="Test User"
TEST_USER_EMAIL=test@example.com
TEST_USER_PASSWORD=
```

It works like the admin seeder: an empty password is generated and printed once, and if a user with that email already exists, nothing about them changes. `php artisan db:seed` runs both seeders, and neither uses a factory, so it is safe in production and on every deploy.

### Admin console

Hosts without shell access, such as Wasmer's hobby plan, can't run artisan from a terminal. Admins can run commands from `/admin/console` instead. The page comes from the [sirmekus/iwu](https://github.com/SirMekus/iwu) package and is set up in `config/iwu.php`. It's linked in the sidebar, opens in a new tab, and asks for the admin's password first. The confirmation lasts 3 hours, set by `AUTH_PASSWORD_TIMEOUT`.

- **Quick commands:** one click each, covering generation sync, processing and retrying queued jobs, migrations, seeding, caches and `about`. Commands that change data ask for confirmation first.
- **Any other artisan command:** type it into the command field, with or without `php artisan`. Shell commands can't run. Commands that never end, wait for input, or would wipe data or take the site down are refused, such as `queue:work`, `tinker`, `db:wipe`, `migrate:fresh`, `down` and `make:*`. The full list is in the package's own config (`custom_commands.blocked`).
- **History:** every run is stored in `iwu_runs` with who ran it, the output and the exit code. The page shows the last 20.

Commands run inside the web request, so the host may stop very long ones. For queued work, use "Process queued jobs", which stops taking new jobs after 50 seconds.

### Changing roles later

```bash
php artisan user:admin someone@example.com            # make an admin
php artisan user:admin someone@example.com --revoke   # back to regular
```

## Credits

Credits are US dollars. Users buy them on the Credits page; the purchase is simulated and no payment is taken. While a generation runs, its maximum estimated price is held from the balance. When it succeeds, it is charged the actual cost. A failure releases the hold and costs nothing. New accounts start with no credits, so buy some before generating.

## Using another image provider

Pixelforge is the only provider built in, but the app isn't tied to it. Controllers, jobs, billing and the pages never read a Pixelforge response directly. They go through a few interfaces and get provider-neutral data back. To use another service, such as OpenAI, you write one class for it and register it in three places.

| Piece                           | Role                                                                                                              |
| ------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| `App\Enums\ImageProvider`       | One case per provider. Its value is saved on each generation (`image_logs.provider`) and used in the webhook URL. |
| `App\Interfaces\ImageGenerator` | **Required.** `generate()`, `fetch()` and `estimate()`.                                                           |
| `App\Interfaces\WebhookHandler` | Optional. `verify()` and `handleWebhook()`, for providers that send webhooks.                                     |
| `App\Interfaces\ReportsUsage`   | Optional. Daily billed usage, so the admin report can reconcile against it.                                       |
| `App\Factory\ImageMaker`        | Maps a provider to its `ImageGenerator` class.                                                                    |
| `App\Services\WebhookService`   | Maps `/webhook/{provider}` to its `WebhookHandler` class.                                                         |

Each generation keeps the provider it was made with. Old Pixelforge generations keep working after you add or switch providers.

### 1. Add the provider

```php
// app/Enums/ImageProvider.php
enum ImageProvider: string
{
    use CreatesArrayFromValues;
    case PIXEL_FORGE = 'pixel-forge';
    case OPEN_AI = 'open-ai';
}
```

Add its credentials to `config/services.php` and `.env`:

```php
// config/services.php
'open_ai' => [
    'key' => env('OPENAI_API_KEY'),
    'url' => env('OPENAI_URL', 'https://api.openai.com/v1'),
    'timeout' => (int) env('OPENAI_TIMEOUT', 120),
],
```

### 2. Write the provider class

Put it next to `app/Repositories/PixelForge.php`, which is a complete, working example. Each method turns the service's responses into the app's own data objects in `app/Data`:

```php
<?php

namespace App\Repositories;

use App\Data\CostEstimate;
use App\Data\GenerationResult;
use App\Data\ImagePrompt;
use App\Enums\Currency;
use App\Enums\ImageStatus;
use App\Exceptions\ImageGenerationException;
use App\Interfaces\ImageGenerator;

class OpenAi implements ImageGenerator
{
    /**
     * Submit once (no retries here). Send $reference as the idempotency key
     * if the API supports one.
     */
    public function generate(ImagePrompt $prompt, string $reference): GenerationResult
    {
        // Call the API with $prompt->prompt, ->size, ->quality and
        // ->referenceImages, translating them to the API's options.
        // On an error response, throw:
        //   new ImageGenerationException('Message for the user', 'error_code', retryable: true|false)

        return new GenerationResult(
            providerId: $response['id'],               // the service's id for this image
            status: ImageStatus::SUCCEEDED,            // or QUEUED / PROCESSING if it is asynchronous
            reference: $reference,
            imageUrl: $imageUrl,                       // a URL the app can download from
            providerCost: $costInNanoUsd,              // what the service charged you, in USD nano units
            usage: $response['usage'] ?? [],
            completedAt: now()->toImmutable(),
        );
    }

    /**
     * Current state of a generation, by the service's id. Used for polling
     * and to get a fresh link if a download link has expired.
     */
    public function fetch(string $providerId): GenerationResult
    {
        // ...
    }

    /**
     * Price range for a prompt, before it is submitted, in nano units of the
     * service's currency. Don't add the markup: the app does that.
     */
    public function estimate(ImagePrompt $prompt): CostEstimate
    {
        return new CostEstimate(
            min: $min,
            max: $max,
            currency: Currency::USD,
            lines: [/* optional breakdown: ['label' => ..., 'detail' => ..., 'min' => ..., 'max' => ...] */],
        );
    }
}
```

Amounts are integers in **nano units**: one billionth of a dollar. Convert decimal prices with `App\Support\Money::toNano('0.042')`, and use bcmath for any arithmetic, as `PixelForge::cost()` does, so nothing is lost to rounding.

### 3. Register it

```php
// app/Factory/ImageMaker.php
return match ($provider) {
    ImageProvider::PIXEL_FORGE => app(PixelForge::class),
    ImageProvider::OPEN_AI => app(OpenAi::class),
};
```

If the provider sends webhooks, implement `WebhookHandler` on the same class. In `handleWebhook()`, turn the payload into a `ProviderEvent` and pass it to `GenerationService::recordWebhook()`, as `PixelForge::handleWebhook()` does. That method takes care of duplicate and out-of-order events. Then register the class:

```php
// app/Services/WebhookService.php
return match (ImageProvider::tryFrom($service)) {
    ImageProvider::PIXEL_FORGE => app(PixelForge::class),
    ImageProvider::OPEN_AI => app(OpenAi::class),
    default => throw new NotFoundHttpException('Webhook service not supported: '.$service),
};
```

Its webhook URL is then `/webhook/open-ai`. Implementing `ReportsUsage` is also optional. Providers without it are left out of the admin report's reconciliation, but their charges and profit are still counted.

### 4. Make it the default

The generate form doesn't send a provider, so new generations use the default in `ImageController`:

```php
// app/Http/Controllers/ImageController.php
private const DEFAULT_PROVIDER = ImageProvider::OPEN_AI;
```

A request can also choose a provider with a `provider` field, which is validated against `ImageProvider`.

### Things to check for a new provider

- **Currency.** Credits are in US dollars, and the app refuses to bill in any other currency. A provider that charges in another currency needs its amounts converted to USD in the provider class.
- **Sizes and qualities.** The form offers the sizes in `ImageRequest::SIZES` and the qualities in `ImageQuality` (low, medium, high). Translate them to the service's options inside `generate()` and `estimate()`, or change those lists if the service supports different ones.
- **Synchronous services.** If the API returns the finished image in the same response, return `ImageStatus::SUCCEEDED` with the cost straight from `generate()`. The user is charged right away, and the provider doesn't need webhooks or polling.
- **Image delivery.** Finished images are downloaded from `GenerationResult::imageUrl` into private storage. If a service returns the image as base64 instead of a link (as some OpenAI models do), you need to store that data somewhere first. For example, the provider class could save it to a temporary file and return a URL to it, or `StoreGeneratedImage` could add media from a base64 string.
- **Idempotency.** "Try again" resubmits with the same `$reference`. Pixelforge uses it as an idempotency key, so a retry can never create, or charge for, a second image. If a service has no idempotency key, a retry after a network timeout could create a duplicate, so make such errors non-retryable or check with the service before resubmitting.
- **Cost accuracy.** Set `providerCost` from what the service reports it charged, such as token usage multiplied by its published rates. That way the admin report matches the service's bill.

## Deploying

Run one command on every deploy:

```bash
php artisan app:deploy
```

It runs these steps in order:

1. Clears cached config, routes, events and views.
2. Runs `migrate --force`.
3. Runs `db:seed --force`, which creates the test user and admin only if they're missing.
4. Clears the application cache. This comes after `migrate` because the cache is stored in the database.
5. Runs `optimize`.

It refuses to run on 32-bit PHP or without bcmath. Migrations and seeding must succeed. If a cache step fails, for example because `bootstrap/cache` isn't writable, the command shows a warning and the deploy carries on.

On Wasmer, the `Anybuild` file sets it as the `after_deploy` command, which Wasmer runs once the new release is live. It replaces Wasmer's default `php artisan migrate`, which asks for confirmation in production and gets cancelled. Don't run it as a `pre-deployment` job: that runs the previous release's code, so new migrations are never applied.

Hosts without a long-running queue worker, such as Wasmer's hobby plan, should set `QUEUE_CONNECTION=sync`. Webhooks and image downloads then run within the webhook request instead of waiting on the queue. A failure returns an error to Pixelforge, which retries the webhook, and processing is idempotent.

## Tests and checks

```bash
php artisan test        # test suite
composer test           # Pint, PHPStan and the test suite
pnpm run check           # frontend lint and formatting
pnpm run types:check     # Vue and TypeScript types
```

Tests never call Pixelforge: every HTTP request is faked.
