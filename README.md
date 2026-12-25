# Feature request backend

Solely backend endpoint with Sanctum authentication that returns token.

## Run locally

Install dependencies, configure a local MySQL database in `.env`, and run migrations:

```bash
composer install
test -f .env || cp .env.example .env
php artisan key:generate
php artisan migrate
```

Start the Laravel development server on port 8000:

```bash
php artisan serve
```

Keep that command running, then use the endpoints below at `http://127.0.0.1:8000`.

## create and test login endpoints in postman

POST `http://127.0.0.1:8000/api/register`
body: `{ "name": "Sec", "email": "sec@here.now", "password": "...", "password_confirmation": "..." }`

Then:
POST `http://127.0.0.1:8000/api/auth`
body: `{ "email": "sec@here.now", "password": "..." }`

## endpoints

### add suggestion
POST suggestion

### admin area
GET ideas top 10 by most voted

### TODO
[x] Add localisation identifiers to api response messages (where necessary)
[x] Modify url and port in .env 8081
[x] Modify db port in .env 3307
[x] Modify app key in .env 
[x] Add frontend url 5174

