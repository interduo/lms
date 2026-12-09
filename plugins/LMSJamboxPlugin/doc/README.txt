Wtyczka Jambox do LMS

WYMAGANIA

Paczki systemowe php-dom, php-calendar
Zależność Composer: laminas/laminas-xmlrpc (oraz guzzlehttp/guzzle już wymagane przez LMS)

INSTALACJA

1) Wtyczkę umieszczamy w katalogu <lms-path>/plugins/LMSJamboxPlugin
2) W katalogu LMS uruchamiamy: composer require laminas/laminas-xmlrpc
   (jeśli jeszcze nie jest w composer.json)
3) Tworzymy dowiązanie symboliczne w katalogu img LMS-a o nazwie LMSJamboxPlugin
do katalogu ../plugins/LMSJamboxPlugin/img
4) Aktywujemy wtyczkę z poziomu menu "Konfiguracja"/"Wtyczki" LMS-a.
5) Katalog <lms-path>/plugins/LMSJamboxPlugin/tmp uczynić zapisywalnym dla serwera
www, np.
	chmod u+w <lms-path>/plugins/LMSJamboxPlugin/tmp
	chown apache <lms-path>/plugins/LMSJamboxPlugin/tmp
6) W CentOS 7 lub 8 ustawiamy odpowiednie zasady etykietowania SELinux katalogu "tmp"
wtyczki, np:
	semanage fcontext -a -t httpd_sys_rw_content_t "<lms-path>/plugins/LMSJamboxPlugin/tmp(/.*)?"
	restorecon -R <lms-path>/plugins/LMSJamboxPlugin/tmp

KONFIGURACJA

Dane rejestracyjne platformy Jambox są przechowywane w ustawieniach LMS:
jambox.username
jambox.password (hasło może być wpisane jawnym tekstem lub powinno być zakodowane MD5
	w formacie tekstowym, szesnastkowym, np. poleceniem: echo -ne "hasło" |md5sum)
jambox.server (domyślnie: https://sms.sgtsa.pl/sms/xmlrpc)

Inne ustawienia:
jambox.http_timeout (domyślnie: 10 [sekund])
jambox.long_timeout (domyślnie: 30 [sekund]) - maksymalny czas przez jaki oczekujemy
	na odpowiedź serwera API przy pobieraniu zdarzeń billingowych
jambox.fake_tariffid (domyślnie: brak) - wskazanie identyfikatora istniejącej taryfy, która będzie ustawiana
	jako powiązana dla nowo tworzonych pozycji faktur (przydatne przy raportach przychodów UKE)
jambox.billing_event_filter (domyślnie: brak) - wyrażenie regularne, do którego dopasowywane są
	z użyciem opisu zdarzenia billingowe, dla których mają zostać wygenerowane obciążenia
jambox.billing_event_description (domyślnie: %desc, zalecane: %desc (konto %cust_number/%account_id))
	- szablon opisu pozycji faktury oraz komentarza operacji finansowej tworzonych przez tvbilling.php.
	Pozwala wskazać, które konto klienta wygenerowało obciążenie (np. zakup usługi premium lub
	poza abonamentem), gdy klient ma w SMS kilka kont. Dostępne zmienne (pola zwracane przez
	funkcję API billingEventsGet):
		%desc - opis obciążenia (be_desc),
		%account_id - ID konta klienckiego w SMS (account_id),
		%cust_number - ID klienta w SMS (cust_number); para %cust_number/%account_id odpowiada
			numerowi konta prezentowanemu na karcie klienta w LMS ("Konto numer"),
		%selling_date - data sprzedaży w formacie RRRR-MM-DD (be_selling_date),
		%package_id - identyfikator produktu odpowiedzialnego za wygenerowanie zdarzenia (package_id),
		%event_id - ID zdarzenia billingowego w SMS (id),
		%msisdn - numer telefonu usługi MVNO (Jambox Mobile), który wygenerował zdarzenie
			(patrz niżej); pusty, gdy numeru nie udało się ustalić.
jambox.billing_event_msisdn_description (domyślnie: wartość jambox.billing_event_description,
	zalecane: %desc (tel. %msisdn)) - szablon opisu używany zamiast
	jambox.billing_event_description dla zdarzeń, dla których ustalono numer telefonu MVNO.
jambox.billing_event_msisdn_lookup (domyślnie: false) - czy skrypt tvbillingimport.php ma
	ustalać numer telefonu MVNO dla importowanych zdarzeń billingowych (zmienna %msisdn).
	SMS nie przekazuje numeru w zdarzeniach billingowych, więc po włączeniu tej opcji dla
	każdego klienta pobierane są aktywne usługi (custGetSubscriptions, pole msisdn).
jambox.customer_export_confirmation_required (domyślnie: true) - czy po kliknięciu
	przycisku "Eksport do SMS" wymagane jest potwierdzenie przez użytkownika

SKRYPTY

tvbillingimport.php - importuje wszystkie zdarzenia billingowe od 1-szego dnia
	poprzedniego miesiąca do chwili obecnej (zakres możemy zmienić parametrami skryptu 
	--start-date=YYYY/MM/DD oraz --end-date=YYYY/MM/DD).
	Skrypt loguje liczbę pobranych/zapisanych/pominiętych zdarzeń oraz błędy SQL
	na stderr (wcześniej ciche niepowodzenia INSERT były niewidoczne w logach).
	Przy odnowieniach umów w trakcie miesiąca SGT może zwrócić kilka zdarzeń
	z tą samą datą sprzedaży — każde musi mieć unikalne id/beid.

tvbilling.php - zależnie od ustawienia jambox.tvbilling_addinvoices
	dodaje pozycje do już istniejących faktur (false - domyślnie) lub tworzy nowe
	faktury z obciążeniami za telewizję (jeśli true).
	Uwaga! Ten skrypt wyszukuje faktury jedynie w dniu bieżącym, chyba, że zmienimy
	dzień parametrem skryptu --fakedate=YYYY/MM/DD. Skrypt ten odszukuje niefakturowane
	zdarzenia billingowe tv pobrane skryptem tvbillingimport.php od 1-szego dnia
	poprzedniego miesiąca do chwili obecnej.

tvcustidupdate.php - pozwala zaktualizować id klientów pobranych z bazy SGT
    w bazie klientów w LMS (aktualizacja pola 'tv_cust_number' w tabeli 'customers').
    --customer-external-id - parametr pozwala wymusić dopasowanie klienta z LMS
        do klienta w bazie SGT na podstawie PESEL i NIP (NIP także gdy PESEL
        nie dał unikalnego trafienia). Pełna synchronizacja nie czyści powiązań
        z góry — usuwa tylko numery niepotwierdzone w danym przebiegu.
    --incremental - pomija rekordy już poprawnie powiązane; poprawia niespójne.
    Uwaga: tv_cust_number jest unikalne; przeniesienie usługi w trakcie miesiąca
    przy tym samym cust_number wymaga wcześniejszego zafakturowania eventów
    starego płatnika (customerid w tv_billingevent jest snapshotem z importu).

BLOKOWANIE/ODBLOKOWANIE

Wtyczka rejestuje poprzez hooki bin/lms-notify.php dodatkową akcję "jambox-locks":
a) dla kanału "block" - wykonywane są następujące czynności:
- zawieszane jest naliczanie opłat za usługi TV na poziomie kartoteki klienta,
- zawieszane są konta TV w systemie SGT/SMS (poprzez API),
b) dla kanału "unblock" wykonywane są następujące czynności:
- odwieszane jest naliczanie opłat za usługi TV na poziomie kartoteki klienta,
- odwieszane są konta TV w systemie SGT/SMS (poprzez API).
