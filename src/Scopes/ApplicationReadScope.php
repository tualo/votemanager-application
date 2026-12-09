<?php

namespace Tualo\Office\VoteManagerApplication\Scopes;

use Tualo\Office\Basic\Scope;

class ApplicationReadScope extends Scope
{
    protected static string $identifier = 'votemanager-application.read';
    protected static array $name = ['EN' => 'View applications', 'DE' => 'Bewerbungen einsehen'];
    protected static array $description = [
        'EN' => 'View visible fields of applications in enabled states.',
        'DE' => 'Sichtbare Felder von Bewerbungen in freigegebenen Zuständen einsehen.',
    ];
}
