# Validation

Validation is done via attributes on DTO (Data Transfer Object) properties. DTOs are auto-hydrated from the request body and validated before reaching the controller.

## Request DTOs

```php
<?php
declare(strict_types=1);

namespace App\Dto;

use MonkeysLegion\Validation\Attributes\{NotBlank, Length, Email, Range, Choice};

final readonly class CreateUserRequest
{
    public function __construct(
        #[NotBlank]
        #[Length(min: 2, max: 255)]
        public string $name,

        #[NotBlank]
        #[Email]
        public string $email,

        #[NotBlank]
        #[Length(min: 8, max: 64)]
        public string $password,

        #[Range(min: 18, max: 120)]
        public int $age,

        #[Choice(['admin', 'user', 'guest'])]
        public string $role = 'user',
    ) {}
}
```

## Using DTOs in Controllers

```php
#[Route('POST', '/users', name: 'users.create')]
public function create(CreateUserRequest $dto): Response
{
    // $dto is already validated — if invalid, a 422 is returned automatically
    $user = $this->service->create($dto);
    return Response::json(['data' => $user], 201);
}
```

## Validation Attributes

| Attribute | Purpose |
|-----------|---------|
| `#[NotBlank]` | Value must not be empty/null |
| `#[Length(min, max)]` | String length constraint |
| `#[Email]` | Must be a valid email address |
| `#[Range(min, max)]` | Numeric range constraint |
| `#[Choice([...])]` | Must be one of the allowed values |
| `#[Pattern(regex)]` | Must match a regex pattern |
| `#[Url]` | Must be a valid URL |
| `#[Date]` | Must be a valid date |
| `#[DateTime]` | Must be a valid datetime |
| `#[Uuid]` | Must be a valid UUID |
| `#[Unique(entity, field)]` | Must be unique in the database |
| `#[WhenExists]` | Validate only when the field is present |

## Validation Error Response

When validation fails, a 422 Unprocessable Entity response is returned:

```json
{
    "errors": {
        "email": ["The email field must be a valid email address."],
        "password": ["The password must be at least 8 characters."]
    }
}
```

## Preview validation on a server-rendered form

The Live starter includes a standalone browser module, `/assets/js/validation-preview.js`, that can be used alongside MonkeysJS. It does not change Live component actions or automatically enable previews for forms. Use it only with a same-origin POST route explicitly configured with `PrecognitiveValidationMiddleware` after authentication, authorization, CSRF, and throttling. Sending the header alone to an ordinary write route does not prevent it from saving.

```js
import { createValidationPreview } from '/assets/js/validation-preview.js';

const preview = createValidationPreview('/account/validation-preview-demo', csrfToken);
const result = await preview.check({ label: 'Sample', quantity: 2, includeNote: false });
```

Send the whole typed JSON DTO, not raw `FormData` strings. Keep one helper per form and call `preview.cancel()` when input changes, when submitting normally, and when leaving the page. Superseded results resolve to `undefined`. A preview is valid only on `204` with `Precognition-Success: true`; a `422` with an `errors` list of `{field, message}` entries returns field errors. A valid preview does not replace validation on submit.

To try the opt-in example, install the starter dependencies (including Validation `^2.3`), set `VALIDATION_PREVIEW_DEMO_ENABLED=true` in `.env`, restart the app, sign in as a verified user and open `/account`. **Check values** leaves the saved values unchanged. **Save example values** submits without the preview header and stores the sample in the current session. Reload the page to see it. The usual session bookkeeping still runs during preview. Run `node --test tests/Frontend/validation-preview.test.mjs` and `vendor/bin/phpunit --filter ValidationPreviewDemoTest` to exercise the helper and route.

## Custom Validation

Create custom validation rules by implementing the validator interface:

```php
#[Attribute]
final class StrongPassword implements ValidationAttribute
{
    public function validate(mixed $value, ValidationContext $ctx): ?string
    {
        if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/', $value)) {
            return 'Password must contain uppercase, lowercase, and a number.';
        }
        return null; // null = valid
    }
}
```

## Conditional Validation

```php
public function __construct(
    #[NotBlank]
    #[Length(min: 2, max: 255)]
    public string $name,

    #[WhenExists]
    #[Email]
    public ?string $email = null,  // Only validated if present
) {}
```
