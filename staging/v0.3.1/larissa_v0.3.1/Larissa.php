<?php
namespace RigbysCloud\Larissa;

class Larissa extends \ExternalModules\AbstractExternalModule
{
    public function connected(): bool
    {
        return (string) db_result($this->query('SELECT 1', []), 0) === '1';
    }
}
