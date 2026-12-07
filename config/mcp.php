<?php

/*
 * Only the settings Bathys uses. The package's defaults fill in the rest.
 */
return [

    /*
     * Where an AI client may send Ryan back after he approves it. Any client can
     * register itself (that is how MCP discovery works), so without this list a
     * look-alike client could send the approval code to its own site. Loopback
     * addresses cover clients that run on Ryan's computer (Claude Code, OpenClaw),
     * on any port. See ADR-0013.
     */
    'redirect_domains' => [
        'https://claude.ai',
        'https://claude.com',
        'http://localhost',
        'http://127.0.0.1',
    ],

    'custom_schemes' => [],

    'authorization_server' => null,

];
