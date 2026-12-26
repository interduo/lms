# LMS — zasady pracy

**Najważniejsza zasada** — przed implementacją znajdź analogiczne rozwiązanie w LMS. Zastosuj istniejący wzorzec, jeśli jest poprawny i bezpieczny.

## Wynik zadania

- **Implementacja** kończy się otwarciem lub aktualizacją PR i podaniem linku. Sprawdź repozytorium źródłowe, docelowe i gałąź bazową. Jeśli dla zadania istnieje już PR, zaktualizuj go. Nie scalaj go samodzielnie.
- **Przegląd** kończy się raportem. Nie zmieniaj kodu, nie twórz commitów ani PR.
- Zacznij od `git status --short --branch` i `git remote -v`. Zachowaj cudze zmiany. Pracuj na gałęzi zadania.

## Minimalny diff

- Zmieniaj wyłącznie kod potrzebny do realizacji zadania. Nie porządkuj przy okazji formatowania, importów, nazw ani zależności. Nie edytuj `vendor/` ani wygenerowanych plików.
- W PHP twórz tablice przez `[]` zamiast `array()`. Nie konwertuj niepowiązanych fragmentów. Zachowaj zgodność z PHP 8.1+ i wymaganiami `composer.json`.
- **Nowe testy uruchamiaj poza repozytorium.** Istniejące pliki testowe pozostaw bez zmian. Nowe scenariusze, dane i skrypty weryfikacyjne twórz w katalogu tymczasowym poza drzewem Git. Nie umieszczaj ich w żadnym commicie.

## Ponowne wykorzystanie komponentów LMS

- Sprawdź, jak inne moduły korzystają z istniejących metod, walidatorów, szablonów, komponentów interfejsu i funkcji JavaScript.
- Jeśli komponent spełnia wymagania, użyj go bez zmian. Jeśli brakuje jednej możliwości, rozważ minimalne rozszerzenie z zachowaniem zgodności z dotychczasowymi wywołaniami. Nowy komponent twórz tylko wtedy, gdy istniejących nie da się sensownie wykorzystać ani rozszerzyć.
- Dla statusów, typów i flag używaj istniejących stałych LMS zamiast magicznych wartości. Sprawdź znaczenie stałej w jej definicji i innych wywołaniach.
- Prześledź wywołania od `modules/` przez `lib/LMS.class.php` do `lib/LMSManagers/`. Przed dodaniem SQL sprawdź istniejące metody, np. `$LMS->GetCustomerName($id)` i `$LMS->GetCustomerEmail($id)`. Porównaj filtry, uprawnienia, wynik dla braku danych i liczbę zapytań. Unikaj zapytań w pętli.
- **Nie duplikuj logiki biznesowej między PHP i JavaScript.** Reguły definiuj i egzekwuj w PHP. W JavaScript korzystaj z wyników lub ograniczeń przekazanych przez serwer. Walidacja w przeglądarce służy wyłącznie wygodzie użytkownika.
- Korzystaj z `ConfigHelper`, `trans()`, szablonów `templates/default/` i funkcji `lib/SmartyPlugins/`. Zachowaj kontrakty hooków, odpowiedzi AJAX i zmienne Smarty.

## SQL i schemat bazy

- Przekazuj wartości osobno do LMSDB, np. `$DB->GetOne('SELECT id FROM customers WHERE id = ?', [$id])`. LMSDB rozwija `?` w `_query_parser()` po stronie PHP. Nie cytuj parametrów ani znaczników. Sprawdź liczbę i kolejność argumentów.
- Nazwy tabel, kolumn i kierunki sortowania wybieraj ze stałej mapy dozwolonej dla danego zapytania. Nie wstawiaj do SQL tekstu z żądania.
- Gdy dane pochodzą z powiązanych tabel, unikaj `WHERE … IN (SELECT …)` i pobierania listy ID w osobnym zapytaniu. Preferuj `LEFT JOIN`, gdy trzeba zachować także rekordy bez dopasowania. Jeśli wymagane jest dopasowanie, użyj `INNER JOIN` lub `EXISTS`.
- Po zmianie złączeń sprawdź przypadki z zerem, jednym i wieloma dopasowaniami. Zachowaj zakres uprawnień, liczebność wyników, sumy, paginację i obsługę `NULL`. Porównaj plany przez `EXPLAIN`, jeśli celem jest wydajność.
- Dla zgodności MySQL i PostgreSQL korzystaj z `?NOW?`, `?LIKE?`, `Concat()`, `GroupConcat()` i `RegExp()` zgodnie z przeznaczeniem. Pamiętaj, że `GetAll()` może zwrócić `null`.
- Przy zmianie schematu rdzenia utrzymuj w jednym commicie obie migracje `lib/upgradedb/{mysql,postgres}.NNNNNNNNNN.php`, aktualizację `dbinfo`, `DBVERSION` w `lib/LMSDB_common.class.php` oraz odpowiednie zmiany w `doc/lms.mysql` i `doc/lms.pgsql`.

## Bezpieczeństwo

- **Uprawnienia i IDOR.** Przy każdym żądaniu sprawdź na serwerze uprawnienia do operacji, oddziału i konkretnego obiektu. Stosuj te same ograniczenia w widokach, AJAX, pobieraniu plików i eksporcie. Przy braku uprawnień odmów dostępu.
- **Walidacja i CSRF.** Sprawdzaj typ, zakres i dopuszczalne wartości. Dla operacji zmieniających stan korzystających z sesji stosuj mechanizm ochrony CSRF projektu. Nie zmieniaj danych przez GET.
- **XSS.** Koduj dane przy wyświetlaniu odpowiednio do kontekstu HTML, atrybutu, URL lub JavaScript. Unikaj wstawiania niezaufanego HTML do DOM.
- **SSRF.** Ogranicz połączenia wychodzące do dozwolonych protokołów, hostów, portów i adresów IP. Wyłącz automatyczne przekierowania lub sprawdzaj każdy kolejny cel.
- **Pliki i Path Traversal.** Sprawdzaj rozmiar, rozszerzenie i rzeczywisty typ pliku. Nadawaj nazwy na serwerze, przechowuj pliki poza katalogiem publicznym i sprawdzaj, czy docelowa ścieżka pozostaje w dozwolonym katalogu.
- **Eksport i poufność.** Eksportuj wyłącznie dozwolone pola i rekordy. Zabezpiecz tekst w CSV i arkuszach przed interpretacją jako formuły. Nie umieszczaj sekretów ani danych klientów w logach diagnostycznych, commitach i opisach PR.

## Weryfikacja lokalna

- Odtwórz błąd przed poprawką i powtórz ten sam scenariusz po niej. Sprawdź też dotychczasowe poprawne zachowanie. Uruchom pasujące istniejące testy przez `vendor/bin/phpunit --do-not-cache-result <ścieżka>`.
- Dla zmienionych plików dobierz `php -l <plik>`, `vendor/bin/phpcs --standard=phpcs3.xml <plik>`, `php devel/smartylint.php <szablon>` lub `jshint <plik>`. Przeczytaj komunikaty Smarty.
- Przy zmianach dostępu sprawdź lokalnie zarówno operację dozwoloną, jak i odmowę dla użytkownika bez uprawnień lub spoza właściwego oddziału.
- Zmiany SQL sprawdź na odizolowanych bazach obu silników. Dla LMSDB uwzględnij polskie znaki, apostrofy, `?`, `%`, ukośniki odwrotne, `NULL` i listy. Dla migracji sprawdź aktualizację i czystą instalację.

## Commity i PR

Jeden commit obejmuje jeden spójny efekt funkcjonalny. Łącz zależne zmiany w PHP, SQL i szablonach. Rozdziel niezależne poprawki nawet w tym samym pliku, używając `git add -p`. Każdy commit powinien działać samodzielnie po zastosowaniu poprzednich.

Zacznij tytuł każdego commitu dokładnie jednym z poniższych prefiksów. Po nim krótko opisz efekt po angielsku.

| Prefiks | Zastosowanie | Przykład |
| --- | --- | --- |
| `bugfix:` | Naprawa błędu | `bugfix: preserve empty customer filters` |
| `improvement:` | Uproszczenie lub optymalizacja | `improvement: reuse customer names in the invoice list` |
| `enhancement:` | Rozszerzenie funkcji | `enhancement: add a customer group filter` |
| `devel:` | Narzędzia programistyczne, konfiguracja budowania lub CI | `devel: lint changed PHP files in CI` |
| `security:` | Poprawa bezpieczeństwa | `security: enforce access checks on customer exports` |

- Przed commitem sprawdź `git diff --cached` i `git diff --cached --check`. Nie dodawaj podpisów współautorstwa ani automatycznych stopek w commitach i PR.
- Przed wysłaniem przejrzyj `git log --format=%B --stat <baza>..HEAD` i `git diff <baza>...HEAD`. Sprawdź prefiksy, brak wpisów `Co-authored-by`, testów i pobocznych zmian w każdym własnym commicie.
- W PR opisz krótko problem, efekt zmian i wyniki lokalnej weryfikacji. Wymień pominięte kontrole. Po publikacji potwierdź gałąź bazową i listę commitów.

## Raport z przeglądu

Przy przeglądzie cyklicznym porównaj SHA wszystkich gałęzi z ostatnim udanym przeglądem. Za pierwszym razem sprawdź ostatnie 24 godziny. Uwzględnij nowe gałęzie i zmiany historii. Każdy SHA analizuj raz.

Czytaj diff i kontekst wywołań. Oceń końcowy efekt całej serii. Pisz zwięźle po polsku, od najważniejszych ustaleń. Podaj link do commitu, `plik:linia`, skutek i poprawkę. Oddziel potwierdzone błędy od ryzyk i opcjonalnych uproszczeń. Zaznacz braki weryfikacji.
