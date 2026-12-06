# 3.28.38 – Accetta l’indice già corretto dopo la scelta parziale

La conferma di un posto parziale in lista d’attesa non fallisce più quando la persona rimasta nel gruppo è già al primo posto. Il database può correttamente segnalare zero righe modificate per un aggiornamento che non cambia il valore; il trasferimento della persona scelta e le altre scritture restano verificati nella stessa transazione.

Include anche la correzione di priorità della versione 3.28.37 per usare i posti liberi prima di proporre un ingresso parziale a una coppia in attesa.
