<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Media;
use Illuminate\Console\Command;

/**
 * Données de départ d'une instance, une seule fois : médias, flux, médias sans flux et
 * correspondances proposées (data/). Sans effet si des médias existent déjà, pour ne jamais
 * écraser ce que l'équipe a réglé. Lancée à chaque déploiement (clevercloud/post_build.sh).
 */
final class InstallInstance extends Command
{
    protected $signature = 'lacrue:install';

    protected $description = 'Charge les données de départ de l’instance si la base est vide';

    public function handle(): int
    {
        if (Media::query()->exists()) {
            $this->info('Médias déjà présents : rien à charger.');

            return self::SUCCESS;
        }

        $this->call('db:seed', ['--force' => true]);
        $this->info(sprintf('Instance prête : %d médias.', Media::query()->count()));

        return self::SUCCESS;
    }
}
