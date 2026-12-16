$ErrorActionPreference = 'Stop'
$nic = @(Get-NetAdapter | Where-Object { $_.MacAddress -eq $mac.Replace(':','-') })
if ($nic.Count -ne 1) { exit 11 }
$idx = $nic[0].ifIndex
if (Get-NetRoute -InterfaceIndex $idx -DestinationPrefix '0.0.0.0/0' -ErrorAction SilentlyContinue) { exit 13 }
if (Get-NetIPAddress -InterfaceIndex $idx -AddressFamily IPv4 -ErrorAction SilentlyContinue | Where-Object { $_.IPAddress -notlike '169.254.*' }) { exit 13 }
if ($mode -eq 'check') { Write-Output 'Windows'; exit 0 }
if ($mode -ne 'apply') { exit 11 }
New-NetIPAddress -InterfaceIndex $idx -IPAddress $addr -PrefixLength 24 -AddressFamily IPv4 | Out-Null
for ($i=0; $i -lt 8; $i++) {
    Start-Sleep -Seconds 1
    $ip = Get-NetIPAddress -InterfaceIndex $idx -IPAddress $addr -AddressFamily IPv4
    if ($ip.AddressState -eq 'Preferred') { exit 0 }
    if ($ip.AddressState -eq 'Duplicate') {
        Remove-NetIPAddress -InterfaceIndex $idx -IPAddress $addr -Confirm:$false
        exit 14
    }
}
exit 15
