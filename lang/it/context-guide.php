<?php

return [
    'title' => 'Come usare questa pagina',
    'write' => 'Per chi può modificare i dati operativi',
    'manage' => 'Per proprietari e manager del team',
    'read_only' => 'Il tuo ruolo nel team corrente è in sola lettura. Puoi consultare i dati operativi, ma le modifiche spettano a un membro autorizzato.',
    'demo' => 'Stai usando la demo. Queste istruzioni descrivono il workspace persistente; le azioni nella demo non creano dati reali del team.',
    'pages' => [
        'dashboard' => [
            'steps' => [
                'Controlla la prossima azione suggerita e la checklist di prontezza prima di aprire un modulo.',
                'Consulta il percorso guidato del tuo ruolo; la checklist riflette i dati reali del workspace.',
            ],
            'write' => 'Completa un passaggio operativo mancante nella sezione collegata, poi torna alla dashboard per controllare i progressi.',
        ],
        'garage' => [
            'steps' => [
                'Filtra i mezzi per nome o stato e apri il mezzo corretto.',
                'Consulta componenti, configurazioni e sessioni collegati per ricostruire lo storico tecnico.',
            ],
            'write' => 'Usa Aggiungi mezzo per registrare il mezzo fisico; registra separatamente le installazioni dei componenti.',
        ],
        'components' => [
            'steps' => [
                'Cerca il componente fisico per nome o numero di serie.',
                'Controlla l’installazione attiva, l’utilizzo tracciato e lo storico degli interventi.',
            ],
            'write' => 'Registra il componente e i contatori di utilizzo, poi annota l’installazione effettiva sul mezzo corretto.',
        ],
        'configurations' => [
            'steps' => [
                'Seleziona il mezzo e la configurazione.',
                'Confronta l’ultima versione con le parti installate e consulta le versioni precedenti per ricostruire lo storico.',
            ],
            'write' => 'Crea una nuova versione quando cambi componenti fisici; non sovrascrivere le configurazioni storiche.',
        ],
        'setups' => [
            'steps' => [
                'Seleziona il mezzo e il profilo di setup corretto.',
                'Confronta le regolazioni salvate e consulta gli snapshot di sessione per conoscere i valori effettivamente utilizzati.',
            ],
            'write' => 'Crea o duplica un profilo, inserisci le regolazioni reali e selezionalo durante la registrazione della sessione.',
        ],
        'circuits' => [
            'steps' => [
                'Trova il circuito e consulta l’elenco dei layout.',
                'Verifica che il layout e la sua lunghezza corrispondano alla pista utilizzata nella sessione.',
            ],
            'write' => 'Aggiungi il circuito o layout mancante prima di registrare le attività in pista; utilizza lunghezze verificate.',
        ],
        'events' => [
            'steps' => [
                'Apri il weekend di gara corretto controllando date e stato.',
                'Consulta iscrizioni, programma, task, note e sessioni collegate.',
            ],
            'write' => 'Crea l’evento, aggiungi le iscrizioni e organizza programma e attività prima di registrare le sessioni.',
        ],
        'sessions' => [
            'steps' => [
                'Filtra le sessioni per mezzo, tipologia o ordine cronologico.',
                'Apri la sessione corretta per consultare configurazione, setup, meteo, tempi e utilizzo.',
            ],
            'write' => 'Scegli il mezzo reale, il layout e la configurazione allineata; verifica i dati prima di finalizzare la sessione.',
        ],
        'maintenance' => [
            'steps' => [
                'Controlla gli intervalli e gli interventi in scadenza o scaduti.',
                'Verifica il contatore del componente e gli interventi già registrati prima di pianificare un lavoro.',
            ],
            'write' => 'Crea un ordine di lavoro o registra l’intervento eseguito sul contatore corretto; annota soltanto il lavoro realmente completato.',
        ],
        'expenses' => [
            'steps' => [
                'Filtra i costi per categoria e cerca nelle descrizioni.',
                'Controlla il record o evento collegato e distingui l’elenco filtrato dai totali del workspace.',
            ],
            'write' => 'Registra i costi manuali con importo, data e categoria effettivi; evita di duplicare i costi generati automaticamente.',
        ],
        'timing' => [
            'steps' => [
                'Scegli una sessione registrata e consulta i suoi giri.',
                'Confronta il miglior tempo e i singoli giri nello stesso contesto operativo.',
            ],
            'write' => 'Aggiungi un tempo manuale soltanto alla sessione corretta; verifica il formato del tempo prima di salvare.',
        ],
        'telemetry' => [
            'steps' => [
                'Seleziona sessione, mezzo o pilota per limitare i dati importati.',
                'Scegli le acquisizioni disponibili per esaminare i tempi e confrontare i canali registrati.',
            ],
            'write' => 'Importa il file di acquisizione supportato nella sessione corretta; verifica i dati importati prima di confrontarli.',
        ],
        'team' => [
            'steps' => [
                'Controlla il team selezionato e il tuo ruolo attivo.',
                'Passa soltanto a un team di cui sei membro attivo; gli elenchi operativi seguono la selezione.',
            ],
            'manage' => 'Invita i collaboratori con il ruolo minimo necessario; controlla o revoca gli inviti in attesa dalla pagina Team.',
        ],
        'insights' => [
            'steps' => [
                'Imposta l’intervallo temporale del report o seleziona il weekend pertinente.',
                'Interpreta totali e confronti tenendo conto delle sessioni concluse e dei costi sottostanti.',
            ],
        ],
        'control_center' => [
            'steps' => [
                'Controlla la checklist di prontezza e gli avvisi del workspace.',
                'Usa i filtri dell’audit per risalire a una modifica; i documenti privati appartengono al workspace corrente.',
            ],
            'manage' => 'Esporta un backup del workspace prima di manutenzioni o migrazioni programmate. Importa soltanto in un workspace intenzionalmente vuoto.',
        ],
        'tasks' => [
            'steps' => [
                'Usa i filtri di stato ed evento per trovare le attività che richiedono attenzione.',
                'Controlla assegnatario, scadenza ed evento associato prima di coordinarti con il team.',
            ],
            'write' => 'Crea o aggiorna un task per l’evento corretto; segna il task come completato solo quando il lavoro è terminato.',
        ],
        'pit_mode' => [
            'steps' => [
                'Verifica il mezzo, l’evento e la sessione attivi prima del lavoro in pista.',
                'Controlla la sessione attiva e le informazioni su pressioni e note già registrate.',
            ],
            'write' => 'Usa le azioni rapide per acquisire giri, pressioni e note reali; verifica il riepilogo prima di terminare la sessione.',
        ],
        'follow_ups' => [
            'steps' => [
                'Consulta gli avvisi ancora aperti e apri il record collegato.',
                'Verifica se ogni avviso richiede ancora attenzione sulla base della situazione reale.',
            ],
            'write' => 'Completa un avviso soltanto dopo aver risolto l’elemento sottostante.',
        ],
        'championships' => [
            'steps' => [
                'Apri il campionato e consulta tappe e partecipanti.',
                'Controlla il sistema di punteggio e i risultati prima di interpretare la classifica.',
            ],
            'write' => 'Configura tappe e punteggi oppure verifica l’anteprima di un’importazione prima di confermare i risultati.',
        ],
        'contracts' => [
            'steps' => [
                'Apri il contratto stagionale pertinente e controlla date e stato.',
                'Consulta le partecipazioni agli eventi collegate e le estensioni registrate.',
            ],
            'write' => 'Collega la partecipazione corretta o registra un’estensione confermata, senza riscrivere le condizioni storiche.',
        ],
        'calendar' => [
            'steps' => [
                'Seleziona un giorno o un mese per consultare la tua agenda personale.',
                'Apri un appuntamento per verificare date, orario locale e note. Puoi aggiungere o modificare i tuoi appuntamenti.',
            ],
        ],
        'profile' => [
            'steps' => [
                'Controlla il nome e l’indirizzo email del tuo account.',
                'Se modifichi l’email, completa nuovamente la verifica quando richiesta.',
            ],
        ],
        'appearance' => [
            'steps' => [
                'Seleziona l’opzione di aspetto disponibile e controlla la leggibilità.',
                'Le preferenze grafiche cambiano l’interfaccia, non i dati del team.',
            ],
        ],
        'security' => [
            'steps' => [
                'Controlla le impostazioni di autenticazione del tuo account.',
                'Mantieni privati i codici di recupero e verifica di poter accedere al metodo di verifica prima di modificarlo.',
            ],
        ],
        'studio_updates' => [
            'steps' => [
                'Consulta gli aggiornamenti esistenti e lo stato di pubblicazione.',
                'Controlla anteprima, lingua e contenuti allegati prima di pubblicare un aggiornamento.',
            ],
        ],
        'user_admin' => [
            'steps' => [
                'Cerca l’account interessato e verificane l’identità.',
                'Controlla le impostazioni di accesso prima di eseguire o confermare una modifica.',
            ],
        ],
        'newsletter' => [
            'steps' => [
                'Controlla lo stato di iscrizione alla newsletter.',
                'Salva la preferenza email; non cambia gli avvisi operativi del workspace.',
            ],
        ],
    ],
];
