<?php

use App\Mcp\Servers\KhataFlowServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::local('khataflow', KhataFlowServer::class);