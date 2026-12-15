# Modul MIA POS pentru CS-Cart

Integrați sistemul de plată **MIA POS** în magazinul dumneavoastră CS-Cart pentru a accepta plăți online prin coduri QR și cereri directe de plată (RTP).

Versiunea 1.0.6

## Descriere

MIA POS, furnizat de Finergy Tech, permite procesarea sigură a plăților folosind coduri QR și Request to Pay. Modulul suportă actualizarea automată a statutului comenzilor și mai multe limbi.

### Funcționalități
- Acceptați plăți prin coduri QR.
- Suport pentru plăți Request to Pay (RTP).
- Actualizare automată a statutului comenzilor.
- Procesare sigură a plăților folosind semnătura.
- Suport multilingv: RO, RU, EN.

## Cerințe
- Cont MIA POS de la Finergy Tech.
- CS-Cart versiunea **4.7.2+**.
- În magazin trebuie configurată moneda MDL (codul MDL, cu cursul față de moneda principală); cumpărătorul plasează comanda în MDL.
- Cursul MDL se ia din setările magazinului la crearea plății. Plata își păstrează suma în MDL, deci o schimbare ulterioară a cursului nu afectează plățile deja începute. Suma se rotunjește după numărul de zecimale al monedei MDL din magazin: păstrați două.
- PHP 7.2 sau o versiune mai nouă.
- Extensii PHP activate: **curl**, **json**, **openssl**.
- Certificat SSL activ pentru tranzacții sigure.

## Instalare
1. Descărcați arhiva modulului MIA POS.
2. În panoul de administrare CS-Cart, accesați **Add-ons** > **Manage add-ons**.
3. Încărcați și instalați modulul MIA POS folosind butonul **Upload & Install**.
4. După instalare, accesați **Administrare** > **Metode de plată** și apăsați „+” pentru a adăuga o nouă metodă.
5. În lista **Processor**, selectați **MIA POS**.
6. Configurați setările necesare în fila **Configure** și salvați.

## Actualizarea de la versiunea 1.0
1. Copiați doar dosarele `app/` și `design/` din arhiva nouă peste cele instalate, păstrând căile lor. Nu copiați fișierele README și dosarul `var/` din arhivă în rădăcina web a magazinului: fișierele README ar putea fi citite de oricine, iar modulul folosește fișierele `var/langs` doar la instalare. **Nu** dezinstalați și nu reinstalați modulul: dezinstalarea șterge tabelul `mia_pos_payments`, golește setările metodelor de plată MIA POS și le dezactivează, astfel comenzile în curs își pierd plata MIA POS și nu mai pot fi achitate prin ea.
2. Versiunea 1.0.1 adaugă variabilele de limbă `mia_pos.text_payment_processing`, `mia_pos.error_order_busy` și `mia_pos.error_payment_start`. Copierea fișierelor nu le adaugă: până când le adăugați în **Administrare** > **Limbi** > **Traduceri**, mesajele apar în engleză în toate limbile. Textele EN, RO și RU sunt în `app/addons/mia_pos/database/data.sql`.
3. O plată începută pe versiunea 1.0.2 într-un magazin a cărui monedă principală nu este MDL nu se potrivește ca sumă după actualizarea la 1.0.3, iar comanda nu este marcată ca achitată; comanda primește o notă pentru personal. Verificați manual astfel de comenzi. Dacă plata cumpărătorului a fost primită, decideți manual dacă o atribuiți comenzii sau o returnați cumpărătorului; cereți cumpărătorului să plătească din nou doar dacă plata nu a fost primită. Este mai bine să actualizați când nu există plăți MIA POS începute, dar neachitate.
4. Versiunea 1.0.4 funcționează imediat după copierea fișierelor: sumele plăților noi se păstrează în stocarea proprie a magazinului (tabelul `storage_data`), iar niciun tabel nu se modifică. O plată începută pe o versiune anterioară nu are suma salvată și se verifică la fel ca în 1.0.3: față de totalul comenzii convertit la cursul MDL din momentul confirmării plății. Până la finalizarea unor astfel de plăți, nu schimbați cursul MDL și nu dezactivați moneda MDL.
5. Versiunea 1.0.5: setările nu trebuie introduse din nou. Copiați ambele dosare înainte să deschideți metoda de plată: pagina nouă de setări fără dosarul nou `app/` ar șterge cheia secretă salvată. Apoi goliți cache-ul șabloanelor, altfel magazinul poate afișa în continuare pagina veche de setări: deschideți o dată panoul de administrare cu `?ctpl` adăugat la adresă (`admin.php?ctpl`, cu numele scriptului dvs. de administrare).
6. Versiunea 1.0.5 adaugă variabilele de limbă `mia_pos.text_order_processed` și `mia_pos.secret_key_saved` și schimbă textul `mia_pos.text_payment_processing`. Nu trebuie adăugat nimic: cumpărătorul primește ambele mesaje în EN, RO sau RU chiar din modul, inclusiv în locul textului standard anterior. Doar nota de sub câmpul cheii din pagina de setări apare în engleză până adăugați `mia_pos.secret_key_saved`. Dacă ați schimbat dvs. textul `mia_pos.text_payment_processing`, el se păstrează: adăugați în el rugămintea de a nu plăti din nou.
7. Versiunea 1.0.6 adaugă variabilele de limbă `mia_pos.error_secret_key_address` și `mia_pos.error_base_url_https`, două mesaje pentru administrator. Nu trebuie adăugat nimic: până le adăugați, aceste mesaje apar în engleză.

## Setări
1. **Merchant ID**: Identificatorul unic MIA POS.
2. **Terminal ID**: Oferit de MIA POS în timpul înregistrării.
3. **Cheie secretă**: Cheie pentru autentificarea API. Pagina de setări nu afișează cheia salvată: lăsați câmpul gol pentru a o păstra sau introduceți o cheie nouă pentru a o înlocui.
4. **URL API**: Endpoint pentru comunicarea cu API-ul MIA POS. O adresă nouă trebuie să înceapă cu `https://`. Când o schimbați, introduceți cheia secretă pentru noua adresă.
5. **Statuturi ale comenzilor**:
    - **Plata în așteptare**: Statut pentru plățile în așteptare.
    - **Plata reușită**: Statut pentru plățile finalizate cu succes.
    - **Plata eșuată**: Statut pentru plățile nereușite.
6. **Limbă**: Selectați limba preferată pentru pagina de plată (RO, RU, EN).
7. **Redirect Direct** *(opțional)*: Când este activat și tipul de plată este QR, utilizatorii mobili sunt redirecționați automat către aplicația bancară la deschiderea paginii de checkout, fără a fi necesară apăsarea manuală a unui buton. Pagina continuă să verifice statusul plății în fundal și redirecționează către URL-ul de succes/eșec la finalizare.

### Schimbarea Terminal ID
Modulul acceptă doar plățile unui Terminal ID setat într-una dintre metodele de plată MIA POS ale magazinului. După schimbarea Terminal ID, o plată începută înainte de schimbare nu mai finalizează comanda: callback-ul este refuzat, iar în logul de erori PHP și în jurnalul de evenimente al magazinului apare rândul "the terminal of the payment is not the Terminal ID of any MIA POS payment method".
1. Schimbați Terminal ID când nicio comandă nu așteaptă o plată MIA POS.
2. Dacă rămân astfel de comenzi, găsiți plata fiecăreia în MIA POS după numărul comenzii. Dacă este achitată, setați manual statutul comenzii. Dacă nu, cumpărătorul poate plăti din nou.

## Log de depanare
Callback-urile refuzate înainte de verificarea semnăturii se scriu în jurnalul de evenimente al magazinului doar cu `MIA_POS_DEBUG` activat. Două refuzuri se scriu indiferent de această setare, în logul de erori PHP și în jurnalul de evenimente, fiecare cel mult o dată la 10 minute: un callback al unui terminal care nu este în setări (vedeți "Schimbarea Terminal ID") și unul cu câmpuri pe care modulul nu le cunoaște. Ca să vedeți toate refuzurile cât configurați modulul, adăugați `define('MIA_POS_DEBUG', true);` în `config.local.php` și ștergeți linia când ați terminat. Callback-urile cu semnătură validă se scriu în jurnalul de evenimente indiferent de această setare; refuzurile lor, plățile care nu pot fi aplicate, o verificare a semnăturii care nu poate rula (HTTP 503) și erorile din timpul procesării unui callback (HTTP 500) ajung și în logul de erori PHP; MIA POS retrimite astfel de callback-uri.

## Testare
1. Utilizați mediul de test MIA POS și datele de test furnizate de Finergy Tech.
2. Simulați plăți și verificați actualizarea statutului comenzilor.
3. Verificați notificările callback pentru plăți reușite și eșuate.

## Istoricul versiunilor

### 1.0.6
- La schimbarea adresei API trebuie introdusă cheia secretă pentru această adresă.
- O adresă API nouă trebuie să înceapă cu `https://`. Adresa deja salvată funcționează în continuare.
- Mesajele pentru cumpărător apar pe toate versiunile CS-Cart acceptate, 4.7.2 și mai noi. Și în `addon.xml` versiunea minimă este acum 4.7.2.

### 1.0.5
- Câmpul cheii din pagina de setări este întotdeauna gol: cheia secretă salvată nu se afișează. Un câmp gol păstrează cheia salvată. După actualizarea de la 1.0.0-1.0.4 setările nu trebuie introduse din nou.
- Un callback refuzat pentru că terminalul lui nu este Terminal ID al niciunei metode de plată MIA POS lasă un rând în logul de erori PHP și în jurnalul de evenimente, fără valori, și cu `MIA_POS_DEBUG` oprit (atunci cel mult unul la 10 minute). Ce faceți cu comenzile începute înainte de schimbarea Terminal ID: vedeți "Schimbarea Terminal ID".
- Numărul comenzii dintr-un callback este acceptat doar dacă este format din cifre.
- Cumpărătorul care deschide linkul de revenire al unei comenzi pe care magazinul a procesat-o deja mai departe (expediată sau anulată, de exemplu) vede că această comandă a fost deja procesată, nu o eroare de verificare a plății.
- Mesajul "Plata dvs. este în curs de procesare" îi cere acum cumpărătorului să nu plătească din nou și rămâne pe pagină până când cumpărătorul îl închide.
- Plata curentă a comenzii se citește din nou sub blocarea comenzii, împreună cu statutul ei: când cumpărătorul tocmai a început o plată nouă, un callback sau o revenire de pe pagina de eșec pentru o plată anterioară nereușită nu mai schimbă comanda.
- Când cumpărătorul apasă din nou butonul de plată în timp ce MIA POS încă procesează prima cerere sau comanda se actualizează chiar atunci, i se cere să încerce din nou peste un minut, fără cuvintele "Plata a eșuat".
- Dezinstalarea modulului șterge tot ce păstrează acesta în stocarea proprie a magazinului, nu doar sumele salvate.

### 1.0.4
- Plata se verifică față de suma în MDL pentru care a fost creată, nu față de totalul comenzii convertit din nou la cursul curent. Schimbarea cursului MDL sau dezactivarea monedei MDL după începerea plății nu mai lasă în așteptare o comandă achitată. Suma se salvează pentru fiecare plată a comenzii, astfel o plată anterioară a comenzii se verifică față de propria sumă.
- Dacă totalul comenzii s-a schimbat după începerea plății, plata pentru totalul anterior nu finalizează comanda, iar personalul primește o notă.
- Când suma nu se potrivește, nota pentru personal și jurnalul arată ce s-a comparat: suma plății și suma salvată, totalul anterior și cel curent al comenzii sau faptul că magazinul nu are un curs MDL utilizabil. Rândul din jurnal despre o comandă fără sumă MDL utilizabilă indică motivul.
- La un callback repetat pentru o comandă pe care această plată a achitat-o deja se răspunde că este achitată, și atunci când totalul comenzii sau cursul MDL s-a schimbat între timp.
- Dacă suma nu poate fi salvată la începerea plății, plata continuă, jurnalul primește un rând, iar plata se verifică la fel ca în 1.0.3. Dacă suma salvată este deteriorată, comanda rămâne în așteptare, iar personalul primește o notă; dacă nu poate fi citită, la callback se răspunde cu eroare, iar MIA POS îl repetă.
- La dezinstalarea modulului, sumele salvate se șterg.

### 1.0.3
- Suma plății MIA POS este acum în MDL: când moneda principală a magazinului nu este MDL, totalul comenzii este convertit cu cursul MDL setat în magazin, iar aceeași sumă este verificată la confirmarea plății.
- O comandă fără un curs MDL utilizabil (moneda lipsește sau cursul ei este zero ori invalid) nu se achită cu această metodă: nu se creează nicio plată, iar cumpărătorul vede mesajul că moneda nu este suportată.

### 1.0.2
- Când cumpărătorul pornește din nou plata aceleiași comenzi (apasă de două ori butonul de plată sau plătește dintr-o a doua filă), modulul trimite către MIA POS aceeași cerere, astfel încât, cât timp plata anterioară încă poate fi achitată, cumpărătorul primește acea plată în loc de una nouă. Pentru aceasta este nevoie de un server MIA POS care returnează plata unei cereri repetate; un server fără această regulă creează o plată nouă, ca înainte.
- Linkurile de revenire poartă un singur token pe comandă, calculat din cheia secretă, terminal și comandă. Linkurile plăților anterioare ale comenzii duc la verificarea plății ei curente; o plată anterioară achitată achită în continuare comanda prin callback-ul ei.
- Plata nu pornește fără cheia secretă: cumpărătorul vede mesajul „Configurarea MIA POS este incompletă. Verificați setările.”, iar MIA POS nu este apelat.
- Revenirea pe pagina de succes când plata nu este încă confirmată afișează mesajul „Plata dvs. este în curs de procesare” și nu modifică comanda: o actualizează callback-ul. Revenirea pe pagina de eșec funcționează ca înainte.

### 1.0.1
- Comanda este marcată ca achitată doar după ce API-ul MIA POS confirmă plata: terminalul acestui magazin, comanda, suma și valuta ei. O comandă în orice status de achitare este considerată achitată.
- Callback-urile cu un câmp pe care MIA POS nu îl semnează, cu o valoare care conține `;` sau fără un câmp obligatoriu sunt refuzate. Orice callback refuzat înainte de verificarea semnăturii primește același răspuns.
- Revenirea cumpărătorului pe pagina de succes sau de eșec modifică comanda doar după răspunsul API-ului MIA POS. Când cumpărătorul revine în timp ce un callback actualizează aceeași comandă, vede mesajul neutru „Plata dvs. este în curs de procesare” în loc de o eroare.
- O plată nouă pornește doar pentru o comandă nouă sau care așteaptă plata. Pornirea ei blochează comanda și o citește din nou: o comandă achitată sau închisă între timp își păstrează statusul și nu se pornește o plată nouă.
- Dacă cumpărătorul a pornit plata de două ori și a achitat codul QR anterior, acea plată achită comanda cât timp comanda încă așteaptă plata.
- O plată confirmată care nu poate fi aplicată (comanda este închisă, suma diferă sau comanda este deja achitată cu altă plată: o posibilă plată dublă) lasă comanda neschimbată și primește o notă pentru personal, „received but not applied - check manually”, adăugată o singură dată.
- Refuzurile callback-urilor cu semnătură validă (comandă necunoscută, altă metodă de plată, fără plată MIA POS) și plățile care nu pot fi aplicate se scriu mereu în log ca erori, în jurnalul de evenimente și în logul de erori PHP.
- Când o plată nu poate fi pornită, cumpărătorul vede un text fix de eroare; detaliile erorii (API, baza de date sau PHP) ajung doar în log.
- O eroare la revenirea cumpărătorului pe pagina de succes sau de eșec (a bazei de date, a unui e-mail sau PHP) ajunge doar în log. Cumpărătorul vede pagina comenzii când comanda este achitată, iar altfel, și când comanda nu poate fi citită, mesajul neutru „Plata dvs. este în curs de procesare”, nu o eroare, ca un cumpărător care a plătit să nu plătească din nou. Același mesaj apare și când API-ul MIA POS nu poate fi întrebat despre plată la revenire (nu poate fi accesat sau răspunde cu o eroare) sau arată plata ca reușită, dar comanda nu a putut fi finalizată cu ea (de exemplu, statusul ei nu a putut fi schimbat). Comanda este apoi finalizată de callback: MIA POS îl retrimite timp de aproximativ două zile. O plată reușită care nu corespunde comenzii (altă sumă, alt terminal sau altă comandă) afișează în schimb eroarea de verificare, pentru că nici callback-ul nu o acceptă: magazinul trebuie să verifice acea plată, pe care logul o indică indiferent de setările lui.
- Cererile către API expiră după 10 secunde. Cheia publică MIA POS este păstrată în cache; după o obținere eșuată nu este cerută din nou timp de 60 de secunde.
- Un callback de succes este decis sub blocarea comenzii, după comanda așa cum este în acel moment. Plata MIA POS care achită o comandă se înregistrează în informațiile de plată ale comenzii (ID-ul tranzacției) înainte ca comanda să fie marcată achitată, astfel o a doua plată a aceleiași comenzi este recunoscută mereu, chiar și cât timp prima se aplică încă.
- O plată confirmată pentru o comandă deja achitată fără o plată MIA POS înregistrată (marcată achitată manual, prin altă metodă de plată sau înainte de această versiune) primește și ea nota pentru personal și o eroare în log: o posibilă plată dublă.
- Pornirea unei plăți nu mai rescrie comanda (produse, sumă, datele clientului) dintr-un coș de cumpărături; coșul se golește după plată doar pentru un cumpărător înregistrat. Când comanda este actualizată chiar în acel moment, cumpărătorul este rugat să încerce din nou peste un minut.
- Un cumpărător care revine cu un link ce nu corespunde plății curente a comenzii, de exemplu linkul unui cod QR anterior al aceleiași comenzi, vede mesajul neutru „Plata dvs. este în curs de procesare” în loc de „Sesiune expirată sau invalidă”. Comanda este apoi actualizată de callback.
- Un callback este verificat cu setările API ale metodei de plată a comenzii. Metodele de plată ale aceluiași terminal cu setări API diferite sunt o eroare de configurare: callback-ul primește un răspuns de eroare și se scrie în log, iar comanda nu se schimbă. O plată reușită primește și nota pentru personal pe comandă, deoarece MIA POS nu mai trimite callback-ul după aproximativ două zile.
- Callback-urile refuzate înainte de verificarea semnăturii se scriu în jurnalul de evenimente doar cu `MIA_POS_DEBUG` (vedeți Log de depanare). În textele din callback scrise în log, caracterele de control sunt înlocuite, și în logul de erori PHP.

## Suport
Pentru asistență, contactați:
- Website: [https://finergy.md/](https://finergy.md/)
- Email: [info@finergy.md](mailto:info@finergy.md)
