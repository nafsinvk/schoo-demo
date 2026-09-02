<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Config\Database;
use App\Middleware\AuthMiddleware;
use App\Models\StreamModel;

/**
 * Curriculum streams. Same shape as the subjects screen: a list, an inline blank row to
 * add one, and a remove that says what it costs.
 */
class StreamController
{
    private StreamModel $streams;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();
        $this->streams = new StreamModel(Database::getConnection());
    }

    public function index(): void
    {
        View::render('streams/index', ['streams' => $this->streams->all(false)]);
    }

    public function save(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Location: /admin/streams');
            exit();
        }

        foreach ((array) ($_POST['stream'] ?? []) as $id => $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name !== '') {
                $this->streams->update((int) $id, $name, trim((string) ($row['short_name'] ?? '')));
            }
        }

        $newName = trim((string) ($_POST['new_stream']['name'] ?? ''));
        if ($newName !== '') {
            $this->streams->create($newName, trim((string) ($_POST['new_stream']['short_name'] ?? '')));
        }

        Session::flash('message', 'Streams saved.');
        header('Location: /admin/streams');
        exit();
    }

    public function retire(int $id): void
    {
        $stream = $this->streams->find($id);
        if (!$stream) {
            Session::flash('error', 'No such stream.');
            header('Location: /admin/streams');
            exit();
        }

        // Refusing rather than orphaning: a class whose stream vanished would drop out of
        // every grouped list without anyone being told why.
        $count = $this->streams->classCount($id);
        if ($count > 0) {
            Session::flash('error', sprintf(
                '%s still has %d class%s. Move them to another stream first.',
                $stream['name'], $count, $count === 1 ? '' : 'es'
            ));
        } else {
            $this->streams->retire($id);
            Session::flash('message', "Removed {$stream['name']}.");
        }

        header('Location: /admin/streams');
        exit();
    }
}
