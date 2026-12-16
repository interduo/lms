# LMS — przegląd zabezpieczeń z 16 grudnia 2026 r.

Przegląd defensywny objął ustawienia paneli, konfiguracje serwerów, instalatory, zależności i CI w [lmsgit/lms@7892451eb](https://github.com/lmsgit/lms/tree/7892451eb0a1a53b5331096390e4bd6af4efe66c). Testy wykonano lokalnie, bez testów penetracyjnych i dostępu do produkcji.

## Najważniejsza otwarta kwestia

**Composer nadal dopuszcza pakiety objęte ostrzeżeniami** (`audit.block-insecure=false`). Włączenie blokady uniemożliwiło rozwiązanie zależności. Wymaga to uzgodnienia wersji bibliotek poczty, PDF i kodów QR oraz sprawdzenia wtyczek. Usunięto wyciszenie ostrzeżenia i ograniczono PhpSpreadsheet do `^5.8.1`. [Poprawka](https://github.com/interduo/lms/commit/300f33962a2bb1b7af32f786c1640c10586c257c)

## Poprawki według priorytetu wdrożenia

| Priorytet | Obszar | Zmiana |
|---|---|---|
| Wysoki | [Instalatory](https://github.com/interduo/lms/commit/a03df824a336805da5a4578e6381214b0888ad72) | Tryb `0640` dla `lms.ini` i weryfikacja SHA-384 instalatora Composera. Na Debianie osobne konto wdrożeniowe, lokalne uwierzytelnianie SCRAM i rola LMS bez uprawnień superużytkownika. |
| Wysoki | [Serwery WWW](https://github.com/interduo/lms/commit/df182f63d522134f7fa09963e97a13ddb69eb598) | Apache i Nginx ograniczają dostęp HTTP do plików wewnętrznych. Przykład Nginx wymaga TLS 1.2 lub 1.3 i wysyła HSTS także przy błędach. |
| Średni | [LMS i Userpanel](https://github.com/interduo/lms/commit/4418461e63624424a0b7d153552f49204e403163) | Domyślne nagłówki `X-Content-Type-Options: nosniff` i `Referrer-Policy: same-origin`. |
| Średni | [Travis CI](https://github.com/interduo/lms/commit/b57e8e99577a47ded07dafd7e0b007912016eec6) | Klucz PGDG przypisany do jednego repozytorium. Dodano istniejące testy regresji PIN-u, szablonów i wyszukiwania. |

## Weryfikacja i wdrożenie

- Apache 2.4 i Nginx 1.26 przeszły testy dostępu do dziewięciu plików. Sprawdzono też TLS, HSTS, ACME i nagłówki przy starcie obu paneli.
- PostgreSQL 17 zaimportował 165 tabel jako użytkownik LMS. Trzy instalatory prawidłowo odrzuciły błędną sumę kontrolną.
- Na PHP 8.4 przeszło sześć poleceń testowych. Symulacja Composera dla PHP 8.1–8.5 pominęła rozszerzenia, skrypty i wtyczki. Pełne instalacje systemowe i zdalne CI pozostają niezweryfikowane.

**Istniejące instalacje** wymagają osobnego zastosowania zmian z `sample/`. Przed ograniczeniem roli LMS sprawdź właścicieli obiektów bazy. Przykłady instalacji wymagają PHP 8.1 lub nowszego.
