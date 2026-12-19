# Modulo Iscrizioni 3.29.11

Nel wizard pubblico i pulsanti di quantità disattivati al minimo e al massimo mostrano il puntatore normale. Il cursore di attesa resta riservato ai pulsanti disattivati con invio in corso. Limiti e conteggio degli iscritti invariati.

Riprodotto il problema sulla 3.29.10. Verificati in WebKit il raggiungimento di entrambi i limiti, la riattivazione e il cursore di invio simulato a 390 e 1280 px, con CSS e JavaScript sorgente e minificati. Test ripetibile con tools/test-quantity-cursor.cjs.
