<?php

namespace Tualo\Office\VoteManagerApplication;

use Tualo\Office\ExtJSCompiler\CompilerHelper;
use Tualo\Office\ExtJSCompiler\ICompiler;

class Compiler implements ICompiler
{
    public static function getFiles()
    {
        return CompilerHelper::getFiles(__DIR__, 'votemanager-application', 10003);
    }
}
