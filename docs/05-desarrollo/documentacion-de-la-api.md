# API documentation

The REST API is described by an OpenAPI 3.1 document generated from the code with [dedoc/scramble](https://scramble.dedoc.co) (ATB-0.15). It is the contract between the Angular app and Laravel.

## Reading it

- Committed copy: [`docs/api/openapi.json`](../api/openapi.json). Import it in any OpenAPI viewer or client generator.
- Interactive pages, local environment only (`APP_ENV=local`): `http://localhost:8000/api/docs` and `/api/docs.json`. In any other environment they answer 403, so a production server never publishes its own API map.

## Keeping it right

Scramble reads routes, form requests, resources, return types and docblocks, so most of the document writes itself. To make an endpoint clearer:

- Type the controller method (`: JsonResource`, `: JsonResponse`) and use API resources or form requests for the shapes.
- Add a short docblock on the controller method for the summary and description.

After changing routes or their shapes, regenerate and commit the document:

```bash
cd backend
composer docs:api
```

The command needs the database from `.env` (route model binding is inspected). `ApiDocumentationTest` fails when `docs/api/openapi.json` is out of date, so CI catches a forgotten update.

## What is documented

Every route under `/api`, including the installer. The documentation pages themselves are left out.
