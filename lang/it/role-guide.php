<?php

return [
    'title' => 'Il tuo percorso guidato — :role',
    'roles' => [
        'owner' => ['label' => 'Proprietario', 'description' => 'Prepara il workspace, delega gli accessi e verifica la prontezza operativa prima della prima uscita in pista.'],
        'manager' => ['label' => 'Manager', 'description' => 'Coordina il team, i weekend di gara, le attività assegnate e i costi.'],
        'mechanic_engineer' => ['label' => 'Meccanico / Ingegnere', 'description' => 'Mantieni coerenti la configurazione fisica, le regolazioni, la manutenzione e le attività registrate in pista.'],
        'driver' => ['label' => 'Pilota', 'description' => 'Consulta il weekend, le sessioni registrate e le prestazioni. Questo ruolo accede ai dati operativi in sola lettura.'],
        'viewer' => ['label' => 'Solo lettura', 'description' => 'Segui il workspace e consulta i dati operativi senza modificarli.'],
    ],
    'steps' => [
        'configure_team' => ['label' => 'Configura gli accessi', 'description' => 'Controlla i membri e invita i collaboratori con il ruolo appropriato.'],
        'register_vehicle' => ['label' => 'Registra un mezzo', 'description' => 'Parti dal mezzo reale e dai suoi dati identificativi.'],
        'prepare_build' => ['label' => 'Allinea la configurazione', 'description' => 'Verifica le installazioni fisiche e salva una versione coerente con il mezzo.'],
        'review_readiness' => ['label' => 'Verifica la prontezza', 'description' => 'Consulta i controlli amministrativi, gli avvisi e le opzioni di backup.'],
        'plan_weekend' => ['label' => 'Pianifica un weekend', 'description' => 'Definisci date, circuito, iscrizioni e programma dell’evento.'],
        'assign_tasks' => ['label' => 'Coordina i task del team', 'description' => 'Assegna attività, priorità e scadenze; controlla l’avanzamento.'],
        'track_costs' => ['label' => 'Monitora i costi', 'description' => 'Controlla le spese e collega i nuovi costi manuali all’attività corretta.'],
        'register_components' => ['label' => 'Registra i componenti', 'description' => 'Identifica le parti fisiche, i loro contatori e il mezzo su cui sono montate.'],
        'prepare_setup' => ['label' => 'Prepara i setup tecnici', 'description' => 'Registra le regolazioni effettive e conserva il setup utilizzato in ogni sessione.'],
        'record_maintenance' => ['label' => 'Gestisci la manutenzione', 'description' => 'Controlla gli intervalli e registra gli interventi solo dopo averli eseguiti.'],
        'record_session' => ['label' => 'Registra l’attività in pista', 'description' => 'Verifica la configurazione allineata e acquisisci i dati reali della sessione.'],
        'review_garage' => ['label' => 'Consulta i mezzi', 'description' => 'Esamina i mezzi e i dati tecnici collegati.'],
        'review_weekend' => ['label' => 'Consulta il weekend', 'description' => 'Controlla iscrizioni, programma e attività del team per l’evento.'],
        'review_sessions' => ['label' => 'Consulta le sessioni', 'description' => 'Esamina le attività registrate, le note e il setup utilizzato.'],
        'review_timing' => ['label' => 'Consulta i tempi sul giro', 'description' => 'Seleziona la sessione corretta e confronta i tempi registrati.'],
        'review_telemetry' => ['label' => 'Consulta la telemetria', 'description' => 'Esamina i dati già importati per la sessione scelta.'],
        'review_maintenance' => ['label' => 'Consulta la manutenzione', 'description' => 'Controlla le scadenze e lo storico degli interventi.'],
    ],
];
