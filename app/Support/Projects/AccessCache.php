<?php

declare(strict_types=1);

namespace App\Support\Projects;

use App\Models\Project;
use App\Models\ProjectAccess;
use Illuminate\Database\Eloquent\Collection;

/**
 * Accessi ai progetti già letti durante la richiesta corrente: una pagina
 * controlla gli stessi permessi molte volte (menu, righe dell'elenco, pulsanti)
 * e senza questo ogni controllo sarebbe una query.
 *
 * Vive quanto la richiesta (binding «scoped») e si svuota quando cambiano
 * accessi o progetti.
 */
final class AccessCache
{
    /** @var array<int, array<int, ProjectAccess>> utente => progetto => accesso */
    public array $accesses = [];

    /** @var array<int, Collection<int, Project>> utente => progetti visibili */
    public array $projects = [];

    /** @var array<string, mixed> altri valori letti una volta per richiesta (stati, palette) */
    private array $values = [];

    /**
     * @template T
     *
     * @param  \Closure(): T  $load
     * @return T
     */
    public function remember(string $key, \Closure $load): mixed
    {
        if (! array_key_exists($key, $this->values)) {
            $this->values[$key] = $load();
        }

        return $this->values[$key];
    }

    public function flush(): void
    {
        $this->accesses = [];
        $this->projects = [];
        $this->values = [];
    }
}
