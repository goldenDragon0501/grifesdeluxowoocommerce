# WP-CLI wrapper with the same outbound block as the web server.
# Example:  .\devtools\wp.ps1 plugin list
. "$PSScriptRoot\_env.ps1"
Set-OutboundBlock
& $Php -d memory_limit=1024M $WpCli --path="$WebRoot" @args
exit $LASTEXITCODE
