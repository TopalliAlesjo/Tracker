<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Protezione: RefreshDatabase svuota il database. Ci si ferma prima se non
     * è SQLite in memoria (es. variabili DB_* impostate da Docker o dal server).
     *
     * @return array<class-string, class-string>
     */
    protected function setUpTraits()
    {
        $connection = config('database.default');
        $database = config("database.connections.$connection.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException("I test devono usare SQLite in memoria, non $connection/$database. Controlla phpunit.xml.");
        }

        return parent::setUpTraits();
    }

    /**
     * Utente collegato da poco: Gestisci non chiede di rifare l'autenticazione
     * (in un test dedicato si verifica la richiesta della password).
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        return parent::actingAs($user, $guard)->withSession(['auth.password_confirmed_at' => time()]);
    }
}
