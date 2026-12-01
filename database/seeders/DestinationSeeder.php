<?php

namespace Database\Seeders;

use App\Models\Destination;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DestinationSeeder extends Seeder
{
    public function run(): void
    {
        // Trascrizione delle foto fornite. Nessuna coordinata o verifica geografica implicita.
        // Le due foto del primo elenco si sovrappongono: ogni destinazione compare una sola volta.
        $destinations = [
            ["Sant'Ambrogio", "Sant'Ambrogio sul Garigliano", 'Via Santa Maria 44', 'Comune e civico da confermare: riga parzialmente tagliata nella foto.'],
            ['Monte S. Giovanni 1', 'Monte San Giovanni Campano', 'Via Le Poste', 'Confermare il comune; numero civico non indicato.'],
            ['Monte S. Giovanni 2', 'Monte San Giovanni Campano', 'Via Le Gotte', 'Confermare comune e lettura della via; numero civico non indicato.'],
            ['Boville Ernica', 'Boville Ernica', 'Via Fontana Rosa 49'],
            ['Fiuggi', 'Fiuggi', 'Via Rettifilo 68', 'Verificare il nome della via trascritto dalla foto.'],
            ['Alatri', 'Alatri', 'Provinciale Santa Cecilia 90', 'Verificare nome della strada e civico nella foto.'],
            ['Veroli', 'Veroli', 'Viale XXI Aprile 2'],
            ['Palestrina', 'Palestrina', 'Via Eliano 7'],
            ['Roma 1', 'Roma', 'Via Diego Angeli 112'],
            ['Roma 2', 'Roma', 'Via Dameta 157', 'Verificare nome della via e civico nella foto.'],
            ['Roma 3', 'Magliano Romano', 'Via di Sotto 8', 'Riferimento Roma 3; verificare lettura della via e comune nella foto.'],
            ['Roma 4', 'Roma', 'Via Eudo Giulioli 25'],
            ['Penna in Teverina', 'Penna in Teverina', 'Borgo Garibaldi 115', 'Verificare localita e civico nella foto.'],
            ['Viterbo 1', 'Viterbo', 'Via Carlo Cattaneo 46'],
            ['Viterbo 2', 'Viterbo', 'Via Carlo Alberto dalla Chiesa', 'Nome abbreviato nella foto; confermare denominazione. Civico non indicato.'],
            ['Viterbo 3', 'Viterbo', 'Via Calabria 6'],
            ['Albano Laziale', 'Albano Laziale', 'Via del Mare 31'],
            ['Pomezia', 'Pomezia', 'Via Ovidio 45'],
            ['Torvaianica', 'Pomezia', 'Lungomare Sirene 526', 'Localita Torvaianica; confermare civico e denominazione della strada.'],
            ['Velletri', 'Velletri', 'Via dei Sarti 315', 'Verificare nome della via e civico nella foto.'],
            ['Anzio', 'Anzio', 'Piazza del Consorzio', 'Numero civico non indicato.'],
            ['S. Felice Circeo', 'San Felice Circeo', 'Via Sabaudia 64'],
            ['Terracina', 'Terracina', 'Via Appia Antica 13'],
            ['Fondi 1', 'Fondi', 'Via Fabio Filzi 60'],
            ['Fondi 2', 'Fondi', 'Piazza Marcello Di Vito', 'Numero civico non indicato.'],
            ['Sperlonga', 'Sperlonga', 'Via C. Colombo 300', 'Confermare nome completo della via e civico nella foto.'],
            ['Itri', 'Itri', 'Via Italo Balbo 143'],
            ['Gaeta', 'Gaeta', 'Corso Cavour 55'],
            ['Campobasso 1', 'Campobasso', 'Via Nino Guerrizio', 'Verificare lettura del nome della via; civico non indicato.'],
            ['Campobasso 2', 'Campobasso', 'Viale Alessandro M. 93', 'Nome della via abbreviato nella foto: completarlo prima di usare per il calcolo.'],
            ['Campobasso 3', 'Campobasso', 'Via Monte Grappa 33'],
            ['Campobasso 4', 'Campobasso', 'Via Lazio', 'Numero civico non indicato.'],
            ['Vinchiaturo', 'Vinchiaturo', 'Via Pianelle', 'Numero civico non indicato.'],
            ['Bojano', 'Bojano', "Via S. D'Acquisto 84"],
            ['Isernia', 'Isernia', 'Via Giovanni XXIII', 'Numero civico non indicato.'],
            ['Larino', 'Larino', 'Contrada Carloccini', 'Verificare lettura della contrada; civico non indicato.'],
        ];

        foreach ($destinations as $row) {
            [$name, $city, $address] = $row;
            // Ripetibile: non duplica e non sovrascrive le correzioni fatte dal gestionale.
            $sourceKey = 'adv-2026-11-'.Str::slug($name);
            if (Destination::query()->where('source_key', $sourceKey)->exists()) {
                continue;
            }

            $destination = Destination::query()->firstOrCreate(['city' => $city, 'address' => $address], [
                'source_key' => $sourceKey,
                'name' => $name,
                'needs_review' => isset($row[3]),
                'notes' => $row[3] ?? null,
            ]);

            if ($destination->source_key === null) {
                $destination->update(['source_key' => $sourceKey]);
            }
        }
    }
}
