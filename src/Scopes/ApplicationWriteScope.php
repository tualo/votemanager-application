<?php

namespace Tualo\Office\VoteManagerApplication\Scopes;

use Tualo\Office\Basic\Scope;

class ApplicationWriteScope extends Scope
{
    protected static string $identifier = 'votemanager-application.write';
    protected static array $name = ['EN' => 'Edit applications', 'DE' => 'Bewerbungen bearbeiten'];
    protected static array $description = [
        'EN' => 'Edit permitted application fields. Also requires the read scope.',
        'DE' => 'Freigegebene Bewerbungsfelder bearbeiten. Der Lesescope ist zusätzlich erforderlich.',
    ];
}
