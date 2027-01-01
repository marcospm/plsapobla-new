<style>
@page { size: A4 portrait; margin: 9mm 10mm; }
.parte { color: #111; font-family: Calibri, Arial, Helvetica, sans-serif; font-size: 10pt; line-height: 1.2; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.parte * { box-sizing: border-box; }
.parte-pagina { break-after: page; }
.parte:last-of-type .parte-pagina:last-child { break-after: auto; }
.parte table { width: 100%; margin: 0; border-collapse: collapse; table-layout: fixed; background: #fff; }
.parte th, .parte td { padding: .5mm 1.5mm; border: .35mm solid #333; color: inherit; font-size: inherit; text-align: center; vertical-align: middle; text-transform: none; letter-spacing: 0; }
.parte th { font-weight: 700; background: none; }
.parte .parte-gris, .parte .parte-gris th { background: #cfcfcf; }
.parte .parte-titulo { background: #bdbdbd; font-weight: 700; text-align: center; }
.parte-titulo-suelto { margin: 2.5mm 0 1.5mm; padding: 1mm; border: .35mm solid #333; }
.parte .parte-texto { text-align: left; white-space: pre-line; overflow-wrap: anywhere; }
.parte .parte-n { width: 22mm; font-weight: 400; }
.parte .parte-h { width: 21mm; }

.parte-cabecera { display: grid; grid-template-columns: 20mm 1fr; gap: 3mm; align-items: center; margin-bottom: 3mm; }
.parte-escudo { display: block; width: 18mm; height: auto; filter: grayscale(1); }
.parte-cabecera h2 { margin: 0 0 1mm; color: inherit; font-family: inherit; font-size: 12pt; font-weight: 700; text-align: center; }
.parte-datos { display: grid; grid-template-columns: 42mm 1fr 42mm; gap: 2mm; align-items: start; font-size: 9pt; }
.parte .parte-data td { height: 10mm; background: #cfcfcf; font-size: 12pt; }
.parte .parte-dias td, .parte .parte-torn td { width: 7mm; font-weight: 700; }
.parte .parte-torn td { width: 14mm; }
.parte .parte-dias tr, .parte .parte-torn tr { height: 4.6mm; }
.parte-firmas { margin-bottom: 2.5mm !important; }
.parte .parte-cp { width: 21mm; font-size: 11pt; }
.parte .parte-firmas tr + tr { height: 8.5mm; }
.parte .parte-ordres tr { height: 6.5mm; }

.parte .parte-actuacio { margin-bottom: 1.6mm; break-inside: avoid; font-size: 9.5pt; }
.parte .parte-actuacio th { width: 21mm; background: #cfcfcf; font-weight: 400; }
.parte .parte-actuacio tr { height: 4.6mm; }
.parte .parte-actuacio .parte-cuerpo { height: 21.5mm; }
.parte .parte-actuacio .parte-cuerpo th { padding: 0; border-width: 0 0 .35mm; background: none; vertical-align: top; }
.parte .parte-actuacio .parte-cuerpo th span { display: block; padding: .5mm 1.5mm; border: .35mm solid #333; border-top: 0; background: #cfcfcf; }
.parte .parte-actuacio .parte-cuerpo td { border-left: 0; vertical-align: top; }
.parte .parte-hora { width: 30mm; }
.parte .parte-actuacio .parte-lloc-rotulo { width: 13mm; }
.parte .parte-lloc { text-align: left; }
.parte-pie-dato { margin: 0 0 1.5mm; font-size: 9pt; text-align: right; }
.parte-notas { padding: 1.5mm; border: .35mm solid #333; white-space: pre-line; overflow-wrap: anywhere; }
</style>
