# LMS — zasady pracy

**Najważniejsza zasada** — przed implementacją znajdź analogiczne rozwiązanie w LMS. Zastosuj istniejący wzorzec, jeśli jest poprawny i bezpieczny.

## Wynik zadania

- **Implementacja** kończy się otwarciem lub aktualizacją PR i podaniem linku, o ile nie ustalono inaczej. Sprawdź repozytorium źródłowe, docelowe i gałąź bazową. Jeśli dla zadania istnieje już PR, zaktualizuj go. Nie scalaj go samodzielnie.
- **Domyślny cel:** bazuj na aktualnym `chilek/lms:master` (`lmsgit/lms` jest nazwą projektu), publikuj gałąź roboczą w `interduo/lms`, a PR kieruj do `chilek/lms:master`, chyba że użytkownik wskazał inną bazę (np. `stable`) lub repozytorium. Aktualizuj istniejący PR; jeśli użytkownik chce tylko gałąź albo sam otworzy PR, nie otwieraj go. Zmiany w `AGENTS.md` dotyczą forka `interduo/lms:master`, nie PR-ów do upstreamu.
- **Przegląd** kończy się raportem. Nie zmieniaj kodu, nie twórz commitów ani PR.
- Zacznij od `git status --short --branch` i `git remote -v`. Zachowaj cudze zmiany. Pracuj na gałęzi zadania.

## Kontrola konfliktów w PR

- Przed rozpoczęciem pracy, otwarciem PR i każdym wysłaniem zmian pobierz aktualną bazę z repozytorium docelowego (`git fetch`). Z niej utwórz nową gałąź zadania. Dla istniejącego PR sprawdź jego faktyczną bazę i pobierz też gałąź źródłową.
- Przed synchronizacją sprawdź `git status --short --branch` i porównaj lokalne commity ze zdalnymi. Chroń lokalne i cudze zmiany, w tym nieśledzone pliki. Przy niezatwierdzonych zmianach pracuj w osobnym `git worktree` lub uzgodnij ich zabezpieczenie z użytkownikiem.
- Przed utworzeniem lub aktualizacją PR sprawdź możliwość scalenia z pobraną bazą (np. `git merge-tree --write-tree <baza> HEAD`). Jeśli gałąź zadania nie zawiera aktualnej bazy, wykonaj rebase na tę bazę lub scal ją z gałęzią zadania, gdy trzeba zachować historię. Rozwiąż konflikty, zachowując intencje obu stron. W razie wątpliwości wstrzymaj publikację i opisz problem.
- Po synchronizacji ponownie sprawdź możliwość scalenia, przejrzyj diff i uruchom odpowiednie testy. Po rebase opublikowanej gałęzi używaj wyłącznie `--force-with-lease` z oczekiwanym SHA po sprawdzeniu zdalnych zmian. Nie wymuszaj zapisu na współdzielonej gałęzi.
- Po otwarciu PR i po każdej jego aktualizacji sprawdź na GitHubie bazę, SHA gałęzi źródłowej i `mergeable`. Jeśli GitHub jeszcze oblicza wynik, ponów kontrolę. Przy konflikcie powtórz synchronizację i weryfikację. Nie zgłaszaj gotowości PR bez potwierdzenia braku konfliktów.

## Minimalny diff

- Zmieniaj wyłącznie kod potrzebny do realizacji zadania. Nie porządkuj przy okazji formatowania, importów, nazw ani zależności. Nie edytuj `vendor/` ani wygenerowanych plików.
- Usuwaj wszelkie sztywne odniesienia w zakresie zadania. Nie wpisuj na stałe nazw własnych, adresów, ścieżek, identyfikatorów ani innych wartości zależnych od kontekstu. Korzystaj z konfiguracji, istniejących stałych i danych aplikacji. W komunikatach używaj neutralnych nazw funkcji. Przed wysłaniem zmian sprawdź też szablony, tłumaczenia, logi, przykłady i dokumentację.
- Nie przekazuj w wywołaniach funkcji wartości domyślnych parametrów.
- W PHP twórz tablice przez `[]` zamiast `array()`. Nie konwertuj niepowiązanych fragmentów. Zachowaj zgodność z PHP 8.1+ i wymaganiami `composer.json`.
- **Nowe testy uruchamiaj poza repozytorium.** Istniejące pliki testowe pozostaw bez zmian. Nowe scenariusze, dane i skrypty weryfikacyjne twórz w katalogu tymczasowym poza drzewem Git. Nie umieszczaj ich w żadnym commicie.

## Ponowne wykorzystanie komponentów LMS

- Sprawdź, jak inne moduły korzystają z istniejących metod, walidatorów, szablonów, komponentów interfejsu i funkcji JavaScript.
- Jeśli komponent spełnia wymagania, użyj go bez zmian. Jeśli brakuje jednej możliwości, rozważ minimalne rozszerzenie z zachowaniem zgodności z dotychczasowymi wywołaniami. Nowy komponent twórz tylko wtedy, gdy istniejących nie da się sensownie wykorzystać ani rozszerzyć.
- Dla statusów, typów i flag używaj istniejących stałych LMS zamiast magicznych wartości. Sprawdź znaczenie stałej w jej definicji i innych wywołaniach.
- Prześledź wywołania od `modules/` przez `lib/LMS.class.php` do `lib/LMSManagers/`. Przed dodaniem SQL sprawdź istniejące metody, np. `$LMS->GetCustomerName($id)` i `$LMS->GetCustomerEmail($id)`. Porównaj filtry, uprawnienia, wynik dla braku danych i liczbę zapytań. Unikaj zapytań w pętli.
- **Nie duplikuj logiki biznesowej między PHP i JavaScript.** Reguły definiuj i egzekwuj w PHP. W JavaScript korzystaj z wyników lub ograniczeń przekazanych przez serwer. Walidacja w przeglądarce służy wyłącznie wygodzie użytkownika.
- Korzystaj z `ConfigHelper`, `trans()`, szablonów `templates/default/` i funkcji `lib/SmartyPlugins/`. Zachowaj kontrakty hooków, odpowiedzi AJAX i zmienne Smarty.
- Do skracania i kodowania tekstu HTML wykorzystuj istniejący modyfikator `|trunescape:długość` (dla podglądu tekstu wielowierszowego `|trunescape:5000|nl2br`). W PHP korzystaj z tej samej logiki w `LMSSmartyPlugins`, jeżeli jest dostępna na danej gałęzi. Nie powielaj kodu `mb_substr()` i `htmlspecialchars()`; przy współdzieleniu modyfikatora zachowaj zgodność istniejących wywołań, encji, długości, wielokropka oraz skompilowanych szablonów.

## Tłumaczenia i panel abonenta

- Nowe komunikaty zapisuj po angielsku w `trans()` (również `{trans(...)}` w Smarty), a polskie tłumaczenia dodawaj do `lib/locale/pl_PL/strings.php` (np. `$_LANG['New message'] = 'Nowa wiadomość';`). Najpierw wyszukaj istniejący klucz i użyj go ponownie. Zachowuj znaczniki podstawień, np. `$a`, oraz interpunkcję w całej tłumaczonej frazie. Nie sklejaj tłumaczeń z oddzielnych fragmentów.
- Panel abonenta (`userpanel/`) ma własną klasę sesji w `userpanel/lib/Session.class.php`, punkt wejścia `userpanel/index.php`, tłumaczenia `userpanel/lib/locale/pl_PL/strings.php` i tłumaczenia modułów w `userpanel/modules/<moduł>/locale/pl_PL/strings.php`. Sprawdź wspólne szablony `userpanel/templates/`, szablony modułów oraz nadpisania w `userpanel/style/bclean/templates/` i `userpanel/modules/<moduł>/style/bclean/templates/`. Zmiany zachowania i wyglądu weryfikuj w obu motywach (`default`, `bclean`), nie zakładaj tożsamości sesji z panelem administracyjnym.

## SQL i schemat bazy

- Przekazuj wartości osobno do LMSDB, np. `$DB->GetOne('SELECT id FROM customers WHERE id = ?', [$id])`. LMSDB rozwija `?` w `_query_parser()` po stronie PHP. Nie cytuj parametrów ani znaczników. Sprawdź liczbę i kolejność argumentów.
- Dla list stosuj `IN ?` i przekazuj tablicę jako pojedynczą wartość parametru (np. `$DB->GetCol('SELECT id FROM customers WHERE id IN ?', [$ids])`). Rozróżniaj parametry zapytania `[$id]` od wartości tablicowej `[$ids]`. Nie wywołuj `Escape()` na danych przekazywanych do `?`, ponieważ parser sam je koduje. Jeśli fragment SQL trzeba złożyć dynamicznie, użyj `' IN ' . $this->db->Escape($ids)`, bez dodatkowych nawiasów; dla list identyfikatorów najpierw użyj `Utils::filterIntegers()`. Jeśli po filtracji lista jest pusta i ma nie dopasować żadnego rekordu, przekaż `[null]` (powstanie `IN (NULL)`), nie `[]` i nie pomijaj ograniczenia dostępu. Zachowaj specjalne znaczenie filtrów, np. wartości oznaczające wszystkie lub brak przypisania.
- Nazwy tabel, kolumn i kierunki sortowania wybieraj ze stałej mapy dozwolonej dla danego zapytania. Nie wstawiaj do SQL tekstu z żądania.
- Gdy dane pochodzą z powiązanych tabel, unikaj `WHERE … IN (SELECT …)` i pobierania listy ID w osobnym zapytaniu. Preferuj `LEFT JOIN`, gdy trzeba zachować także rekordy bez dopasowania. Jeśli wymagane jest dopasowanie, użyj `INNER JOIN` lub `EXISTS`.
- Po zmianie złączeń sprawdź przypadki z zerem, jednym i wieloma dopasowaniami. Zachowaj zakres uprawnień, liczebność wyników, sumy, paginację i obsługę `NULL`. Porównaj plany przez `EXPLAIN`, jeśli celem jest wydajność.
- Dla zgodności MySQL i PostgreSQL korzystaj z `?NOW?`, `?LIKE?`, `Concat()`, `GroupConcat()` i `RegExp()` zgodnie z przeznaczeniem. Pamiętaj, że `GetAll()` może zwrócić `null`.
- **Migracje:** uruchom `devel/dbinfo_version_bump.sh RRRRMMDDNN` z wolnym numerem większym od aktualnego `DBVERSION` na docelowej gałęzi. Skrypt aktualizuje `DBVERSION`, wpisy `dbinfo` w obu schematach i generuje brakujące pliki migracji obu silników wraz z aktualizacją `dbinfo`. Uzupełnij wygenerowane migracje i właściwą strukturę tabel, indeksów i ograniczeń w obu schematach; nie wykonuj ręcznie samego podbicia wersji. Stosuj wzorce z istniejących migracji, w tym `$DB->ResourceExists()` tam, gdzie konieczne jest sprawdzenie istnienia zasobu (w skrypcie migracji użyj `$this->ResourceExists()`). Nie zmieniaj migracji już wydanych. Po rebase ponownie sprawdź kolizje numerów.
- Przy zmianie schematu rdzenia utrzymuj w jednym commicie obie migracje `lib/upgradedb/{mysql,postgres}.NNNNNNNNNN.php`, aktualizację `dbinfo`, `DBVERSION` w `lib/LMSDB_common.class.php` oraz odpowiednie zmiany w `doc/lms.mysql` i `doc/lms.pgsql`.

## Bezpieczeństwo

- **Uprawnienia i IDOR.** Przy każdym żądaniu sprawdź na serwerze uprawnienia do operacji, oddziału i konkretnego obiektu. Stosuj te same ograniczenia w widokach, AJAX, pobieraniu plików i eksporcie. Przy braku uprawnień odmów dostępu.
- W kontrolach dostępu preferuj istniejący `customerview` (uwzględnia wykluczone grupy i oddziały bieżącego użytkownika; sprawdź też zakres typów klientów) zamiast kopiowania warunków dostępu w każdym module. Dla oddziałów sprawdź semantykę `vdivisions` i `CheckDivisionsAccess()`; jeśli widok nie ogranicza uprawnień, nie zakładaj, że sam JOIN zabezpiecza dostęp. Rozszerzenie globalnego widoku uprawnień przygotuj jako niezależną zmianę po prześledzeniu wszystkich jego użytkowników i weryfikacji obu silników bazodanowych.
- **Walidacja i CSRF.** Sprawdzaj typ, zakres i dopuszczalne wartości. Dla operacji zmieniających stan korzystających z sesji stosuj mechanizm ochrony CSRF projektu. Nie zmieniaj danych przez GET.
- **XSS.** Wymagaj `|escape` w Smarty dla wartości, które mogą zawierać niezaufane dane (również dane zapisane wcześniej w bazie oraz argumenty tłumaczeń), w tekście HTML i cytowanych atrybutach, np. `{$name|escape}` i `title="{$name|escape}"`. Jeśli wspólny komponent już koduje dany parametr, nie koduj go drugi raz. W ciągu JavaScript używaj odpowiedniego kodowania, np. `const name = '{$name|escape:'javascript'}';` w bloku `<script>`. Dla struktur przekazywanych z PHP do `<script>` użyj `json_encode()` z flagami `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` i wstaw wyłącznie tak przygotowany JSON. Preferuj cytowane atrybuty `data-*` z `|escape` oraz odczyt przez JavaScript zamiast sklejania kodu w atrybutach `onclick`. Samo `|escape` nie zabezpiecza kontekstu JavaScript ani schematu URL; waliduj dozwolony schemat adresu, koduj jego składowe i końcowy atrybut HTML. W DOM używaj `textContent` lub `.text()` zamiast `.html()` dla niezaufanego tekstu.
- Dla tekstu w JS wykorzystuj istniejące `escapeHtml()` wtedy, gdy trafia do HTML; dla wartości wstawianej przez Smarty do literału JS używaj `|escape:'javascript'`. Jeśli później tekst zostanie zinterpretowany jako HTML (np. tooltip), zabezpiecz także warstwę HTML. Domyślnie używaj zwykłego `|escape`; nie wyłączaj ponownego kodowania encji bez uzasadnienia zgodnością z istniejącymi danymi. Gdy HTML tooltipu jest osadzany w atrybucie HTML, zakoduj najpierw wartości wewnątrz tooltipu, potem cały atrybut; unikaj nieczytelnych zagnieżdżonych `htmlspecialchars(htmlspecialchars(...))`.
- **SSRF.** Ogranicz połączenia wychodzące do dozwolonych protokołów, hostów, portów i adresów IP. Wyłącz automatyczne przekierowania lub sprawdzaj każdy kolejny cel.
- **Pliki i Path Traversal.** Sprawdzaj rozmiar, rozszerzenie i rzeczywisty typ pliku. Nadawaj nazwy na serwerze, przechowuj pliki poza katalogiem publicznym i sprawdzaj, czy docelowa ścieżka pozostaje w dozwolonym katalogu.
- **Eksport i poufność.** Eksportuj wyłącznie dozwolone pola i rekordy. Zabezpiecz tekst w CSV i arkuszach przed interpretacją jako formuły. Nie umieszczaj sekretów ani danych klientów w logach diagnostycznych, commitach i opisach PR.

- **Zgłaszanie luk:** przestrzegaj `SECURITY.md`. Szczegóły niezałatanych podatności i materiały pozwalające je odtworzyć przekazuj wyłącznie uzgodnionym prywatnym kanałem, zgodnie z polityką projektu (`security@lms.org.pl` lub `security@lms.plus`). Nie publikuj ich w publicznych issue, PR, komentarzach, nazwach commitów ani testach. Nie wysyłaj zgłoszenia ani publicznej poprawki ujawniającej lukę bez uzgodnienia z użytkownikiem i maintainerem.

## Środowisko testowe

- W odizolowanym checkoutcie zainstaluj PHP zgodne z `composer.json`, rozszerzenia wymagane przez projekt oraz sterowniki `mysqli` i `pgsql`. Uruchom `composer install` z katalogu głównego LMS, z zależnościami deweloperskimi i standardowymi hookami instalacji. Sprawdź `composer check-platform-reqs`; nie wyłączaj wymagań platformy, żeby ukryć braki środowiska. Jeśli używasz zewnętrznego `vendor_dir`, ustaw odpowiadający mu `COMPOSER_VENDOR_DIR`. Po zmianie klas objętych classmapą odśwież mapę przez `composer dump-autoload`.
- Wzór konfiguracji jest w `sample/lms.ini`. Domyślny plik to `/etc/lms/lms.ini`; `index.php` oraz `userpanel/index.php` obsługują też lokalne `lms.ini` i konfiguracje dla hosta, a eBOK także plik w katalogu nadrzędnym. Skonfiguruj oddzielną instancję testową z sekcją `[database]` (`type`, `host`, `user`, `password`, `database`) i katalogami z `[directories]`. Nie zapisuj danych dostępowych w Git. Zapewnij procesowi PHP wymagane prawa do katalogów roboczych, bez publicznego dostępu do plików prywatnych. Wyłącz rzeczywiste wysyłki i zadania cykliczne.
- Zainstaluj lub uruchom osobne testowe serwery MySQL/MariaDB i PostgreSQL, z dedykowanymi kontami i nowymi bazami (nigdy produkcyjnymi). Przykładowe polecenia w środowisku testowym, ze skonfigurowanym uwierzytelnieniem CLI: `mysql -e 'CREATE DATABASE lms_test CHARACTER SET utf8mb4;'`, `mysql lms_test < doc/lms.mysql`, `createdb -E UTF8 lms_test`, `psql -X -v ON_ERROR_STOP=1 -d lms_test -f doc/lms.pgsql`. Twórz bazę jako uprawnione konto testowe i przyznaj aplikacji prawa tylko do jej bazy/schematu. Dla każdej instancji ustaw odpowiednio `type = mysqli` lub `type = postgres` w `[database]`. Przetestuj czystą instalację i migrację z osobnej kopii schematu wersji bazowej z fikcyjnymi danymi. Przed każdą operacją zmieniającą bazę sprawdź jej adres i nazwę. `.travis.yml` jest przykładem kontroli schematów i lintów, nie pełnym testem działania aplikacji. Jeśli którejś bazy lub ścieżki działania nie udało się uruchomić, jawnie podaj ograniczenie.

## Pluginy

- Przykład struktury i hooków znajdziesz w `plugins/PluginExample/PluginExample.php` oraz `plugins/PluginExample/handlers/`. Korzystaj z `LMSPlugin`, `registerHandlers()` i istniejących hooków `executeHook()`; handler powinien zachować kontrakt danych wejściowych i zwracanych. Sprawdź również zachowanie bez włączonego pluginu.
- Katalog pluginów określa `[directories] plugin_dir` (`PLUGIN_DIR` / `PLUGINS_DIR`; domyślnie `<sys_dir>/plugins`). Nie zakładaj, że pluginy znajdują się wewnątrz checkoutu. Statyczna classmapa `plugins/` w `composer.json` obejmuje tylko ten katalog repozytorium. Gdy plugin jest zewnętrzny, sprawdź jego `composer.json`, autoload i sposób scalania konfiguracji przez `lms/composer-plugin` (`%plugin_dir%/*/composer.json`); sama classmapa rdzenia nie gwarantuje załadowania jego klas. Po zmianie pluginu sprawdź autoload w rzeczywistym układzie katalogów.
- Plugin z własnym schematem używa `PLUGIN_DB_VERSION` i mechanizmu `LMSPlugin::upgradeDb()` (`LMSDB::UpgradeDb()` z katalogami `lib/` i `doc/` pluginu). Migracje umieszczaj w jego `lib/upgradedb/`, a ewentualne schematy w jego `doc/`, według wzorca właściwego dla pluginu i silników. Nie podbijaj wersji bazy rdzenia dla samodzielnej zmiany schematu pluginu.

## Weryfikacja lokalna

- Odtwórz błąd przed poprawką i powtórz ten sam scenariusz po niej. Sprawdź też dotychczasowe poprawne zachowanie. Uruchom pasujące istniejące testy przez `vendor/bin/phpunit --do-not-cache-result <ścieżka>`.
- Dla zmienionych plików dobierz `php -l <plik>`, `vendor/bin/phpcs --standard=phpcs3.xml <plik>`, `php devel/smartylint.php <szablon>` lub `jshint <plik>`. Przeczytaj komunikaty Smarty.
- Przy zmianach dostępu sprawdź lokalnie zarówno operację dozwoloną, jak i odmowę dla użytkownika bez uprawnień lub spoza właściwego oddziału.
- Zmiany SQL sprawdź na odizolowanych bazach obu silników. Dla LMSDB uwzględnij polskie znaki, apostrofy, `?`, `%`, ukośniki odwrotne, `NULL` i listy. Dla migracji sprawdź aktualizację i czystą instalację.

## Commity i PR

Jeden commit obejmuje jeden spójny efekt funkcjonalny. Łącz zależne zmiany w PHP, SQL i szablonach. Rozdziel niezależne poprawki nawet w tym samym pliku, używając `git add -p`. Każdy commit powinien działać samodzielnie po zastosowaniu poprzednich. Większe, niezależne zmiany wydzielaj do dedykowanych PR-ów; nie rozbudowuj zbiorczego PR przy okazji review. Uwagi maintainera scalaj z commitem, którego dotyczą, po sprawdzeniu aktualnej gałęzi bazowej i tego, czy poprawka nie została już przeniesiona do upstreamu.

Zacznij tytuł każdego commitu dokładnie jednym z poniższych prefiksów. Po nim krótko opisz efekt po angielsku.

| Prefiks | Zastosowanie | Przykład |
| --- | --- | --- |
| `bugfix:` | Naprawa błędu | `bugfix: preserve empty customer filters` |
| `improvement:` | Uproszczenie lub optymalizacja | `improvement: reuse customer names in the invoice list` |
| `enhancement:` | Rozszerzenie funkcji | `enhancement: add a customer group filter` |
| `devel:` | Narzędzia programistyczne, konfiguracja budowania lub CI | `devel: lint changed PHP files in CI` |
| `security:` | Poprawa bezpieczeństwa | `security: enforce access checks on customer exports` |
| `bugfix/security:` | Poprawa błędu bezpieczeństwa, zgodnie z konwencją LMS | `bugfix/security: escape customer contact data in webui` |

- Przed commitem sprawdź `git diff --cached` i `git diff --cached --check`. Nie dodawaj podpisów współautorstwa ani automatycznych stopek w commitach i PR.
- Przed wysłaniem przejrzyj `git log --format=%B --stat <baza>..HEAD` i `git diff <baza>...HEAD`. Sprawdź prefiksy, brak wpisów `Co-authored-by`, testów i pobocznych zmian w każdym własnym commicie.
- W PR opisz krótko problem, efekt zmian i wyniki lokalnej weryfikacji. Wymień pominięte kontrole. Po publikacji potwierdź gałąź bazową i listę commitów.

## Raport z przeglądu

Przy przeglądzie cyklicznym porównaj SHA wszystkich gałęzi z ostatnim udanym przeglądem. Za pierwszym razem sprawdź ostatnie 24 godziny. Uwzględnij nowe gałęzie i zmiany historii. Każdy SHA analizuj raz.

Czytaj diff i kontekst wywołań. Oceń końcowy efekt całej serii. Pisz zwięźle po polsku, od najważniejszych ustaleń. Podaj link do commitu, `plik:linia`, skutek i poprawkę. Oddziel potwierdzone błędy od ryzyk i opcjonalnych uproszczeń. Zaznacz braki weryfikacji.
