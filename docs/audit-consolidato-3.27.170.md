# Audit consolidato — 3.27.170

Rapporto aggiornato dal documento 3.27.169. La revisione finale ha aggiunto una guardia server-side per rifiutare `travel_move` e `travel_crew_action` quando i passaggi auto sono disattivati, oltre al controllo già presente sulla lettura della lavagna. Il test MariaDB prova che uno spostamento inviato direttamente viene rifiutato senza invii email. Gli altri esiti e i limiti dell'audit restano quelli descritti qui sotto nel rapporto di base: [audit consolidato 3.27.169](audit-consolidato-3.27.169.md).

La versione 3.27.169 è stata generata e verificata prima di questa correzione e resta immutata. Il rilascio aggiornato è la 3.27.170.
