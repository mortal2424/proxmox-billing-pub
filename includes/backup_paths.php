<?php

/** Dated releases are distributable packages, not installation data. */
function backupIsReleaseArtifact(string $path): bool
{
    return preg_match('/^v?\d+\.\d+\.\d+(?:[-.][a-z0-9]+)*\.(?:tar(?:\.(?:gz|bz2|xz|zst))?|tgz|zip)$/iD', $path) === 1;
}
