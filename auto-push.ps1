# Envoie les modifications sur GitHub des qu'elles sont stables. Laisser la fenetre ouverte, Ctrl+C pour arreter.
#   powershell -ExecutionPolicy Bypass -File .\auto-push.ps1
# (Sans accents : Windows PowerShell 5.1 les lirait mal.)
param([int]$Calme = 60)

Set-Location $PSScriptRoot

# Empreinte de tout ce qui serait envoye (les fichiers ignores, dont .env, n'en font pas partie).
function Get-Etat {
    git -c core.safecrlf=false add -A 2>$null
    git write-tree
}

# Le depot est public : on refuse d'envoyer un mot de passe du fichier .env.
function Test-Secret {
    if (-not (Test-Path .env)) { return $false }
    foreach ($ligne in Get-Content .env) {
        $nom, $valeur = $ligne -split '=', 2
        if ($nom -match 'PASSWORD|PASSE' -and $valeur) {
            if (git grep --cached -l -I -F -e $valeur.Trim("'")) { return $true }
        }
    }
    return $false
}

Write-Host "Surveillance active : envoi apres $Calme secondes sans changement."
while ($true) {
    Start-Sleep -Seconds 5
    $etat = Get-Etat
    if ($etat -ne (git rev-parse 'HEAD^{tree}')) {
        Start-Sleep -Seconds $Calme
        if ((Get-Etat) -ne $etat) { continue }
        if (Test-Secret) {
            Write-Warning "Un mot de passe du .env est dans les fichiers : rien n'est envoye."
            Start-Sleep -Seconds 60
            continue
        }
        git commit -q -m "Mise a jour automatique du $(Get-Date -Format 'yyyy-MM-dd HH:mm')"
    }
    # Envoie aussi les commits restes en attente (coupure reseau par exemple).
    if ([int](git rev-list --count 'origin/main..HEAD') -gt 0) {
        git push -q origin main
        if ($LASTEXITCODE -eq 0) { Write-Host "$(Get-Date -Format HH:mm) envoye sur GitHub." }
        else { Write-Warning "Envoi echoue, nouvel essai dans 1 minute."; Start-Sleep -Seconds 60 }
    }
}
