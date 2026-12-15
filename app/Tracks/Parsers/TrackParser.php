<?php

namespace App\Tracks\Parsers;

use App\Tracks\ParsedTrack;
use App\Tracks\TrackParseException;

interface TrackParser
{
    /**
     * @throws TrackParseException
     */
    public function parse(string $contents): ParsedTrack;
}
