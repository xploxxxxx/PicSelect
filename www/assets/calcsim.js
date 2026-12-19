/* PicSelect 2.13 – „Preise durchspielen“ (aus der früheren Umsatzsimulation Ried, verallgemeinert auf alle Pakete eines Sets).
   Erfundene Stellvertreter-Haushalte ohne Namen reagieren auf Preise (Logit-Wahl mit unterschiedlich preisbewussten Haushalten).
   Ausgangspunkt (R) sind die Preise des Sets: dort gilt genau das Kaufverhalten aus den Annahmen. Nichts wird gespeichert. */
(function () {
  const C = window.CALC, app = document.getElementById('simApp');
  if (!app || !C.pkgs.length) return;
  const $ = s => app.querySelector(s);
  const eur = (v, d = 0) => v.toLocaleString('de-AT', {minimumFractionDigits: d, maximumFractionDigits: d}) + ' €';
  const num = (v, d = 0) => v.toLocaleString('de-AT', {minimumFractionDigits: d, maximumFractionDigits: d});
  const r10 = v => Math.round(v / 10) * 10;
  const clamp = (v, lo, hi) => Math.max(lo, Math.min(hi, v));
  const sig = x => 1 / (1 + Math.exp(-x)), logit = p => Math.log(p / (1 - p));
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));

  // ---- Pakete und Preise ----
  const PK = C.pkgs.map((p, i) => ({...p, i}));
  const J = PK.length;
  const COLORS = ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4', '#7b61d1', '#3aa6b9', '#9a8f2c'];
  const KEYS = [...PK.map(p => 'p' + p.i), ...PK.filter(p => p.dig > 0).map(p => 'd' + p.i), 'x'];
  const LABEL = Object.fromEntries([...PK.map(p => ['p' + p.i, p.name]), ...PK.filter(p => p.dig > 0).map(p => ['d' + p.i, 'Datei-Upgrade ' + p.name]), ['x', 'Ø Einzelkauf']]);
  const setPrices = () => { const o = {}; PK.forEach(p => { o['p' + p.i] = p.price; if (p.dig > 0) o['d' + p.i] = p.dig; }); o.x = Math.max(1, C.extraPrice); return o; };

  // ---- Annahmen aus dem Formular (Anteile je Paket, Bestellquote, Upgrade, Einzelkäufe) ----
  function targets() {
    const p = window.calcParams ? window.calcParams() : C.as, raw = PK.map(k => Math.max(0, p.share[k.key] || 0)), s = raw.reduce((a, b) => a + b, 0) || 1;
    return {part: clamp((p.part || 0) / 100, 0.02, 0.98), share: raw.map(v => v / s), dig: PK.map(k => k.dig > 0 ? clamp((p.dig[k.key] || 0) / 100, 0.005, 0.95) : 0), extra: Math.max(0, p.extra || 0)};
  }

  // ---- Stellvertreter: erfundene Haushalte ohne Namen (fest, damit die Ergebnisse vergleichbar bleiben) ----
  function rng(seed) { let a = seed >>> 0; return () => { a |= 0; a = a + 0x6D2B79F5 | 0; let t = Math.imul(a ^ a >>> 15, 1 | a); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; }; }
  function people(n) {
    const r = rng(86), hh = [], kids = [];
    while (kids.length < n) {
      const u = r(), inc = u < 0.24 ? 'niedrig' : u < 0.74 ? 'mittel' : 'hoch', f = r(), fam = f < 0.66 ? 'Ehepaar' : f < 0.86 ? 'Lebensgemeinschaft' : 'Alleinerziehend';
      const k = r(), total = k < 0.4 ? 1 : k < 0.85 ? 2 : 3, h = {id: hh.length + 1, inc, fam, kids: total, grand: r() < 0.6};
      hh.push(h);
      const here = r() < 0.08 && kids.length < n - 1 ? 2 : 1; // Geschwister im selben Kindergarten
      for (let j = 0; j < here && kids.length < n; j++) kids.push({id: kids.length + 1, hh: h.id - 1, firstYear: r() < 0.3});
    }
    return {hh, kids};
  }

  // ---- Kaufmodell ----
  const INC = {niedrig: {part: -0.16, tilt: -0.5, dig: -0.06, ext: 0.8, beta: 1.4}, mittel: {part: 0.02, tilt: 0, dig: 0, ext: 1, beta: 1.0}, hoch: {part: 0.10, tilt: 0.5, dig: 0.06, ext: 1.2, beta: 0.7}};
  const SCEN = {vorsichtig: {label: 'Vorsichtig', dPart: -0.10, tilt: -0.3, dig: -0.06, ext: 0.7, note: 'Weniger Rücklauf, mehr kleine Pakete, wenig Zusatzverkauf.'},
    realistisch: {label: 'Realistisch', dPart: 0, tilt: 0, dig: 0, ext: 1, note: 'Kaufverhalten genau wie in den Annahmen.'},
    optimistisch: {label: 'Optimistisch', dPart: 0.07, tilt: 0.3, dig: 0.08, ext: 1.35, note: 'Sehr guter Rücklauf, Datei-Upgrade und Einzelkäufe werden aktiv angeboten.'}};
  const SCEN_KEYS = ['vorsichtig', 'realistisch', 'optimistisch'];
  const SENS = {gering: {label: 'Gering', alpha: 0.035, beta: 0.6}, mittel: {label: 'Mittel', alpha: 0.07, beta: 1.2}, hoch: {label: 'Hoch', alpha: 0.12, beta: 2.0}};
  const learnedA = C.learned && C.learned.alpha ? C.learned.alpha.alpha : null;
  if (learnedA) SENS.gelernt = {label: 'Gelernt', alpha: learnedA, beta: clamp(learnedA / 0.07 * 1.2, 0.4, 2.5)};
  const SENS_KEYS = Object.keys(SENS);
  const TAU = 0.8, NODES = 24, ADDON = 1.5, RUNS = 400;
  function PhiInv(p) { p = clamp(p, 1e-9, 1 - 1e-9);
    const a = [-39.69683028665376, 220.9460984245205, -275.9285104469687, 138.3577518672690, -30.66479806614716, 2.506628277459239],
      b = [-54.47609879822406, 161.5858368580409, -155.6989798598866, 66.80131188771972, -13.28068155288572],
      c = [-0.007784894002430293, -0.3223964580411365, -2.400758277161838, -2.549732539343734, 4.374664141464968, 2.938163982698783],
      d = [0.007784695709041462, 0.3224671290700398, 2.445134137142996, 3.754408661907416];
    let q, r;
    if (p < 0.02425) { q = Math.sqrt(-2 * Math.log(p)); return (((((c[0] * q + c[1]) * q + c[2]) * q + c[3]) * q + c[4]) * q + c[5]) / ((((d[0] * q + d[1]) * q + d[2]) * q + d[3]) * q + 1); }
    if (p > 1 - 0.02425) { q = Math.sqrt(-2 * Math.log(1 - p)); return -(((((c[0] * q + c[1]) * q + c[2]) * q + c[3]) * q + c[4]) * q + c[5]) / ((((d[0] * q + d[1]) * q + d[2]) * q + d[3]) * q + 1); }
    q = p - 0.5; r = q * q;
    return (((((a[0] * r + a[1]) * r + a[2]) * r + a[3]) * r + a[4]) * r + a[5]) * q / (((((b[0] * r + b[1]) * r + b[2]) * r + b[3]) * r + b[4]) * r + 1); }
  const ZN = Array.from({length: NODES}, (_, n) => PhiInv((n + 0.5) / NODES));

  // Klassen: gleiche Haushaltsmerkmale verhalten sich gleich – die Kinder werden je Klasse gezählt (schnell)
  const classKey = (c, h) => [h.inc, c.firstYear ? 1 : 0, h.kids >= 3 ? 1 : 0, h.grand ? 1 : 0].join('|');
  function nodeShares(delta, alphas, P) { return alphas.map(a => { const e = PK.map((p, j) => Math.exp(delta[j] - a * P['p' + j])), d = 1 + e.reduce((x, y) => x + y, 0); return [1 / d, ...e.map(v => v / d)]; }); }
  const CAL = new Map();
  function calibrate(cls, scen, sens, R, T) {
    const key = [cls, scen, sens, JSON.stringify(R), JSON.stringify(T)].join('#');
    if (CAL.has(key)) return CAL.get(key);
    const [inc, fy, big] = cls.split('|'), b = INC[inc], s = SCEN[scen];
    const q0 = clamp(T.part + b.part + (fy === '1' ? 0.04 : 0) - (big === '1' ? 0.04 : 0) + s.dPart, 0.02, 0.98);
    const pr = PK.map(p => R['p' + p.i]), mean = pr.reduce((a, v) => a + v, 0) / J, sd = Math.sqrt(pr.reduce((a, v) => a + (v - mean) ** 2, 0) / J) || 1;
    const tilt = b.tilt + s.tilt + (fy === '1' ? 0.2 : 0), w = PK.map((p, j) => Math.max(1e-4, T.share[j]) * Math.exp(tilt * (pr[j] - mean) / sd)), ws = w.reduce((a, v) => a + v, 0);
    const target = w.map(v => q0 * v / ws), aMed = SENS[sens].alpha * b.beta, alphas = ZN.map(z => aMed * Math.exp(TAU * z));
    const delta = target.map((t, j) => Math.log(t / (1 - q0)) + aMed * pr[j]);
    for (let it = 0; it < 400; it++) { const sh = nodeShares(delta, alphas, R), pred = new Array(J).fill(0); sh.forEach(x => { for (let j = 0; j < J; j++) pred[j] += x[j + 1]; });
      let err = 0; for (let j = 0; j < J; j++) { const d = Math.log(target[j] / (pred[j] / NODES)); delta[j] += d; err = Math.max(err, Math.abs(d)); } if (err < 1e-9) break; }
    const out = {delta, alphas}; CAL.set(key, out); return out;
  }
  // Wahrscheinlichkeiten einer Klasse bei den Preisen P (R = Ausgangspreise)
  function probs(cls, scen, sens, P, R, T) {
    const [inc, , , grand] = cls.split('|'), b = INC[inc], s = SCEN[scen], beta = SENS[sens].beta * b.beta, cal = calibrate(cls, scen, sens, R, T), nodes = nodeShares(cal.delta, cal.alphas, P);
    const m = new Array(J + 1).fill(0); nodes.forEach(x => { for (let j = 0; j <= J; j++) m[j] += x[j] / NODES; });
    const rel = (p0, k) => sig(logit(clamp(p0, 0.005, 0.99)) - ADDON * beta * (P[k] / R[k] - 1));
    return {nodes, none: m[0], n: m.slice(1), dig: PK.map((p, j) => p.dig > 0 ? rel(T.dig[j] + b.dig + s.dig, 'd' + j) : 0),
      xq: T.extra * b.ext * s.ext * (grand === '1' ? 1.3 : 1) * 2 * sig(-ADDON * beta * (P.x / R.x - 1))};
  }
  function expected(pop, scen, sens, P, R, T) {
    const k = {buyers: 0, n: new Array(J).fill(0), dig: new Array(J).fill(0), xq: 0};
    pop.cls.forEach((cnt, cls) => { const pr = probs(cls, scen, sens, P, R, T), q = 1 - pr.none;
      k.buyers += cnt * q; k.xq += cnt * q * pr.xq;
      for (let j = 0; j < J; j++) { k.n[j] += cnt * pr.n[j]; k.dig[j] += cnt * pr.n[j] * pr.dig[j]; } });
    return k;
  }
  const revenue = (k, P) => { const r = {pk: PK.map((p, j) => k.n[j] * P['p' + j]), dig: PK.reduce((a, p, j) => a + (p.dig > 0 ? k.dig[j] * P['d' + j] : 0), 0), x: k.xq * P.x};
    r.total = r.pk.reduce((a, v) => a + v, 0) + r.dig + r.x; return r; };
  const gross = (k, P) => revenue(k, P).total;
  const costOf = (k, Cst) => PK.reduce((a, p, j) => a + k.n[j] * (Cst['p' + j] || 0) + k.dig[j] * (Cst.dig || 0), 0) + k.xq * (Cst.x || 0);
  const margin = (k, P, Cst) => gross(k, P) - costOf(k, Cst);

  // ---- Zufallsdurchläufe ----
  function monteCarlo(pop, scen, sens, P, R, T) {
    const PR = new Map(); pop.cls.forEach((_, cls) => PR.set(cls, probs(cls, scen, sens, P, R, T)));
    const r = rng(7919), g = [], runs = [];
    for (let run = 0; run < RUNS; run++) {
      const node = pop.hh.map(() => Math.min(NODES - 1, Math.floor(r() * NODES))), dec = [];
      let tot = 0, buyers = 0;
      pop.kids.forEach(c => { const h = pop.hh[c.hh], pr = PR.get(classKey(c, h)), x = pr.nodes[node[c.hh]], u = r(), o = {pkg: -1, dig: false, xq: 0};
        let acc = x[0];
        if (u >= acc) { for (let j = 0; j < J; j++) { acc += x[j + 1]; if (u < acc) { o.pkg = j; break; } } if (o.pkg < 0) o.pkg = J - 1; }
        if (o.pkg >= 0) { buyers++; o.dig = PK[o.pkg].dig > 0 && r() < pr.dig[o.pkg];
          let L = Math.exp(-pr.xq), p = L, k = 0, uu = r(); while (uu > p && k < 20) { k++; L *= pr.xq / k; p += L; } o.xq = k;
          tot += P['p' + o.pkg] + (o.dig ? P['d' + o.pkg] : 0) + k * P.x; }
        dec.push(o); });
      g.push(tot); runs.push({tot, buyers, dec});
    }
    const sorted = g.slice().sort((a, b) => a - b), q = p => { const i = (sorted.length - 1) * p, lo = Math.floor(i), hi = Math.ceil(i); return sorted[lo] + (sorted[hi] - sorted[lo]) * (i - lo); };
    const mean = g.reduce((a, v) => a + v, 0) / RUNS; let best = runs[0];
    runs.forEach(x => { if (Math.abs(x.tot - mean) < Math.abs(best.tot - mean)) best = x; });
    return {p10: q(0.1), p90: q(0.9), typical: best};
  }

  // ---- Sweetspot ----
  const order = PK.slice().sort((a, b) => a.price - b.price);
  function bounds(R) { const b = {}; KEYS.forEach(k => b[k] = [Math.max(1, Math.round(R[k] * 0.5)), Math.max(2, Math.round(R[k] * 2))]); return b; }
  function valid(P, gap) { for (let i = 1; i < order.length; i++) { const a = order[i - 1], b = order[i], g = a.n === 0 ? 5 : gap; if (P['p' + b.i] < P['p' + a.i] + g) return false; } return true; }
  function optimize(pop, scen, sens, P0, R, T, Cst, gap, minBuyers) {
    const B = bounds(R), P = {...P0}, f = p => { const k = expected(pop, scen, sens, p, R, T); return margin(k, p, Cst) - 1e4 * Math.max(0, minBuyers - k.buyers); };
    if (!valid(P, gap)) for (let i = 1; i < order.length; i++) { const a = order[i - 1], b = order[i]; P['p' + b.i] = Math.max(P['p' + b.i], P['p' + a.i] + (a.n === 0 ? 5 : gap)); }
    let best = f(P), improved = true, guard = 0;
    while (improved && guard++ < 20) { improved = false;
      KEYS.forEach(kx => { let bv = P[kx]; const st = B[kx][1] - B[kx][0] > 120 ? 2 : 1;
        for (let v = B[kx][0]; v <= B[kx][1]; v += st) { const t = {...P, [kx]: v}; if (!valid(t, gap)) continue; const val = f(t); if (val > best + 1e-6) { best = val; bv = v; } }
        if (bv !== P[kx]) { P[kx] = bv; improved = true; } });
      for (const d of [-3, -2, -1, 1, 2, 3]) { const t = {...P}; PK.forEach(p => t['p' + p.i] = P['p' + p.i] + d); // alle Pakete gemeinsam verschieben
        if (PK.some(p => t['p' + p.i] < B['p' + p.i][0] || t['p' + p.i] > B['p' + p.i][1]) || !valid(t, gap)) continue;
        const val = f(t); if (val > best + 1e-6) { best = val; Object.assign(P, t); improved = true; } } }
    const atBound = {}; KEYS.forEach(kx => atBound[kx] = P[kx] <= B[kx][0] || P[kx] >= B[kx][1]);
    const k = expected(pop, scen, sens, P, R, T);
    return {P, value: margin(k, P, Cst), k, atBound, partBinding: minBuyers > 0 && k.buyers < minBuyers + 0.6};
  }

  // ---- Oberfläche ----
  let st = {scen: 'realistisch', sens: learnedA ? 'gelernt' : 'mittel', P: setPrices(), R: setPrices(), C: {}, gap: 10, drop: 10, curve: 'p' + (PK.find(p => p.n > 0) || PK[0]).i,
    hx: (PK.filter(p => p.n > 0)[0] || PK[0]).i, hy: (PK.filter(p => p.n > 0)[1] || PK[PK.length - 1]).i, filter: 'alle'};
  let pop = null, popN = 0;
  function getPop() { const n = clamp(parseInt((document.getElementById('nk') || {}).value) || 80, 5, 600);
    if (!pop || popN !== n) { pop = people(n); popN = n; pop.cls = new Map(); pop.kids.forEach(c => { const k = classKey(c, pop.hh[c.hh]); pop.cls.set(k, (pop.cls.get(k) || 0) + 1); }); CAL.clear(); }
    return pop; }
  const sa = document.getElementById('simAlpha');
  if (sa) sa.textContent = learnedA ? 'Preisempfindlichkeit „Gelernt“: aus deinen Erfahrungen (' + C.learned.alpha.n + ' Werte, Preisunterschiede bis ' + C.learned.alpha.spread + ' €).' : 'Die Preisempfindlichkeit ist noch geschätzt – PicSelect lernt sie, sobald es Erfahrungen mit unterschiedlichen Preisen gibt.';

  app.innerHTML = `
  <div class="sim-controls">
    <div><span class="sim-lab">Szenario</span><div class="sim-seg" id="sScen"></div></div>
    <div><span class="sim-lab">Preisempfindlichkeit der Eltern</span><div class="sim-seg" id="sSens"></div></div>
    <div class="small muted" id="sNote" style="flex:1 1 240px;max-width:46ch"></div>
  </div>
  <div class="sim-kpis">
    <div class="sim-hero"><div class="small muted">Erwarteter Umsatz brutto</div><div class="sim-v" id="kG">–</div><div class="small muted" id="kB"></div></div>
    <div class="sim-tile"><div class="small muted">Netto bei 20 % USt</div><div class="sim-v2" id="kN">–</div><div class="small muted" id="kC"></div></div>
    <div class="sim-tile"><div class="small muted">Kinder mit Bestellung</div><div class="sim-v2" id="kK">–</div><div class="small muted" id="kKp"></div></div>
    <div class="sim-tile"><div class="small muted">Je Besteller</div><div class="sim-v2" id="kPB">–</div></div>
    <div class="sim-tile"><div class="small muted">Je Kind</div><div class="sim-v2" id="kPK">–</div></div>
  </div>
  <div class="grid2">
    <div class="sim-panel"><div class="sim-h"><b>Deine Preise</b><button type="button" class="sim-link" id="sReset">Preise des Sets</button></div>
      <p class="small muted" style="margin:2px 0 0">Ändere einen Preis – alle Zahlen rechnen neu, samt Kaufverhalten. Gespeichert wird nichts; deine echten Preise änderst du unter Vorlagen &amp; Produkte.</p>
      <div class="sim-prices" id="sPrices"></div>
      <p class="small muted" id="sAnchor"></p><button type="button" class="btn small ghost" id="sSetAnchor">Diese Preise als Ausgangspunkt nehmen</button>
      <details style="margin-top:10px"><summary class="small"><b>Deine Kosten je Stück</b> (optional: Labor, Bearbeitung)</summary>
        <p class="small muted">Mit Kosten sucht der Sweetspot den höchsten Ertrag statt den höchsten Umsatz.</p><div class="sim-prices" id="sCosts"></div></details></div>
    <div class="sim-panel"><b>Sweetspot</b><div class="small muted" id="swSub">Wird berechnet …</div>
      <div class="sim-prices" id="sLimits"></div><div class="tablewrap"><table id="swT" class="small"></table></div>
      <div class="actions"><button type="button" class="btn small" id="swApply">Sweetspot-Preise übernehmen</button></div>
      <div class="small muted" style="margin-top:10px">Dieselbe Suche je Preisempfindlichkeit – je weiter die Zeilen auseinanderliegen, desto mehr hängt das Ergebnis an dieser Annahme.</div>
      <div class="tablewrap"><table id="swS" class="small"></table></div></div>
  </div>
  <div class="grid2">
    <div class="sim-panel"><b>Was passiert, wenn du einen Preis änderst</b><div class="small muted">Umsatz nach Bausteinen, nur dieser Preis variiert. Ins Diagramm tippen übernimmt den Preis.</div>
      <div class="sim-chips" id="cKeys"></div><div class="sim-legend" id="cLeg"></div><div id="cBox"></div><div class="small muted" id="cNote"></div></div>
    <div class="sim-panel"><b>Zwei Pakete zusammen</b>
      <div class="row" style="margin-top:6px"><div><label class="sim-lab">Spalten</label><select id="hX"></select></div><div><label class="sim-lab">Zeilen</label><select id="hY"></select></div></div>
      <div id="heat" class="sim-heat"></div><div class="small muted" id="hSub"></div></div>
  </div>
  <div class="grid2">
    <div class="sim-panel"><b>Umsatz je Szenario</b><div class="small muted">Punkt = Erwartungswert, Linie = Spanne, in der 8 von 10 Durchläufen liegen.</div><div id="rng"></div></div>
    <div class="sim-panel"><b>Was die Kinder bestellen</b><div class="small muted">Erwartete Verteilung bei deinen Preisen, in Kindern.</div><div class="sim-legend" id="mLeg"></div><div id="mix"></div></div>
  </div>
  <div class="grid2">
    <div class="sim-panel"><b>Woher der Umsatz kommt</b><div class="small muted" id="compSub"></div><div id="comp"></div></div>
    <div class="sim-panel"><b>Ein typischer Durchlauf</b><div class="small muted" id="tSub"></div>
      <div class="sim-chips" id="tChips"></div><div class="tablewrap" style="max-height:320px;overflow-y:auto"><table id="tT" class="small"></table></div></div>
  </div>`;

  function seg(host, keys, labels, cur, on) { host.innerHTML = keys.map(k => `<button type="button" data-k="${k}" aria-pressed="${k === cur}">${esc(labels[k].label)}</button>`).join('');
    host.onclick = e => { const b = e.target.closest('button'); if (b) on(b.dataset.k); }; }
  function inputs(host, defs, get, onIn) { host.innerHTML = defs.map(([k, l]) => `<label><span class="sim-lab">${esc(l)} €</span><input type="number" min="0" step="1" data-k="${k}" value="${get()[k] ?? 0}"></label>`).join('');
    host.oninput = e => { const i = e.target; if (!i.dataset.k) return; const v = parseFloat(i.value); if (!isFinite(v) || v < 0) return; get()[i.dataset.k] = v; onIn(); }; }
  const priceDefs = KEYS.map(k => [k, LABEL[k]]);
  inputs($('#sPrices'), priceDefs, () => st.P, () => render());
  inputs($('#sCosts'), [...PK.map(p => ['p' + p.i, p.name]), ['dig', 'Datei-Upgrade'], ['x', 'Einzelkauf']], () => st.C, () => render());
  $('#sLimits').innerHTML = `<label><span class="sim-lab">Mindestabstand zwischen den Paketen €</span><input type="number" min="1" step="1" id="sGap" value="${st.gap}"></label>
    <label><span class="sim-lab">Beteiligung darf höchstens sinken um %</span><input type="number" min="0" max="100" step="1" id="sDrop" value="${st.drop}"></label>`;
  $('#sGap').oninput = e => { const v = parseFloat(e.target.value); if (v >= 1) { st.gap = v; schedSweet(); } };
  $('#sDrop').oninput = e => { const v = parseFloat(e.target.value); if (v >= 0 && v <= 100) { st.drop = v; schedSweet(); } };
  const syncPrices = () => app.querySelectorAll('#sPrices input').forEach(i => i.value = st.P[i.dataset.k]);
  $('#sReset').onclick = () => { st.P = setPrices(); st.R = setPrices(); syncPrices(); render(); };
  $('#sSetAnchor').onclick = () => { st.R = {...st.P}; render(); };
  const opts = PK.map(p => `<option value="${p.i}">${esc(p.name)}</option>`).join('');
  $('#hX').innerHTML = opts; $('#hY').innerHTML = opts; $('#hX').value = st.hx; $('#hY').value = st.hy;
  $('#hX').onchange = e => { st.hx = +e.target.value; drawHeat(); }; $('#hY').onchange = e => { st.hy = +e.target.value; drawHeat(); };

  const hasCost = () => Object.values(st.C).some(v => v > 0), objName = () => hasCost() ? 'Ertrag nach Kosten' : 'Umsatz';
  const T0 = () => targets();
  const exp = (P, scen = st.scen, sens = st.sens) => expected(getPop(), scen, sens, P, st.R, T0());

  function render() {
    const p = getPop(), N = p.kids.length, T = T0(), k = exp(st.P), g = gross(k, st.P), mc = monteCarlo(p, st.scen, st.sens, st.P, st.R, T);
    seg($('#sScen'), SCEN_KEYS, SCEN, st.scen, x => { st.scen = x; render(); });
    seg($('#sSens'), SENS_KEYS, SENS, st.sens, x => { st.sens = x; render(); });
    $('#sNote').textContent = SCEN[st.scen].note + ' ' + N + ' bestellfähige Kinder (Eingabe oben bei „Rechnen für“).';
    $('#kG').textContent = eur(r10(g)); $('#kB').textContent = '8 von 10 Durchläufen zwischen ' + eur(r10(mc.p10)) + ' und ' + eur(r10(mc.p90));
    $('#kN').textContent = eur(r10(g / 1.2)); $('#kC').textContent = hasCost() ? 'nach deinen Kosten: ' + eur(r10(margin(k, st.P, st.C))) : '';
    $('#kK').textContent = num(k.buyers) + ' von ' + N; $('#kKp').textContent = num(k.buyers / N * 100) + ' %';
    $('#kPB').textContent = eur(g / Math.max(0.01, k.buyers), 2); $('#kPK').textContent = eur(g / N, 2);
    const same = KEYS.every(x => st.R[x] === setPrices()[x]);
    $('#sAnchor').textContent = 'Ausgangspunkt: ' + PK.map(q => q.name + ' ' + eur(st.R['p' + q.i])).join(' · ') + (same ? ' (Preise des Sets)' : '') + ' – dort kaufen die Eltern genau wie in den Annahmen.';
    drawCurve(); drawHeat();
    // Szenarien
    const all = SCEN_KEYS.map(x => { const kk = exp(st.P, x), m = x === st.scen ? mc : monteCarlo(p, x, st.sens, st.P, st.R, T); return [x, gross(kk, st.P), m.p10, m.p90, kk]; });
    const top = Math.max(...all.map(a => a[3])) * 1.1 || 1;
    $('#rng').innerHTML = all.map(([x, mean, p10, p90]) => `<div class="sim-rr${x === st.scen ? ' on' : ''}" data-k="${x}"><span>${SCEN[x].label}</span><div class="sim-plot">
      <i class="ln" style="left:${p10 / top * 100}%;width:${(p90 - p10) / top * 100}%"></i><i class="dt" style="left:${mean / top * 100}%"></i><em style="left:${Math.min(80, p90 / top * 100)}%">${eur(r10(mean))}</em></div></div>`).join('');
    $('#rng').onclick = e => { const r = e.target.closest('[data-k]'); if (r) { st.scen = r.dataset.k; render(); } };
    // Paketmix
    const cats = [['Kein Auftrag', '#c3c2b7'], ...PK.map((q, j) => [q.name, COLORS[j % COLORS.length]])];
    $('#mLeg').innerHTML = cats.map(c => `<span><i style="background:${c[1]}"></i>${esc(c[0])}</span>`).join('');
    $('#mix').innerHTML = all.map(([x, , , , kk]) => { const vals = [N - kk.buyers, ...kk.n];
      return `<div class="sim-stackrow"><span${x === st.scen ? ' style="font-weight:650;color:var(--ink)"' : ''}>${SCEN[x].label}</span><div class="sim-stack">${vals.map((v, i) => `<i style="flex:${Math.max(v, 0.001)} 1 0;background:${cats[i][1]}" title="${esc(cats[i][0])}: ${num(v, 1)} Kinder">${v >= N / 12 ? num(v) : ''}</i>`).join('')}</div></div>`; }).join('');
    // Bausteine
    const rv = revenue(k, st.P), parts = [...PK.map((q, j) => [q.name, rv.pk[j], COLORS[j % COLORS.length], num(k.n[j], 1) + ' × ' + eur(st.P['p' + j])]), ['Datei-Upgrades', rv.dig, '#9a8f2c', ''], ['Einzelkäufe', rv.x, '#e87ba4', num(k.xq, 1) + ' × ' + eur(st.P.x)]];
    const cmax = Math.max(...parts.map(x => x[1]), 1);
    $('#compSub').textContent = 'Erwartungswert im Szenario „' + SCEN[st.scen].label + '“, brutto.';
    $('#comp').innerHTML = parts.map(x => `<div class="sim-bar"><span>${esc(x[0])}</span><div><i style="width:${x[1] / cmax * 70}%;background:${x[2]}" title="${esc(x[3])}"></i><b>${eur(r10(x[1]))}</b></div></div>`).join('');
    // typischer Durchlauf (Haushalt n, ohne Namen)
    const run = mc.typical;
    $('#tSub').textContent = 'Der Durchlauf, der dem Erwartungswert am nächsten kommt: ' + eur(run.tot) + ' bei ' + run.buyers + ' Bestellern. Haushalte sind erfunden und haben keine Namen.';
    const chips = [['alle', 'Alle'], ['buy', 'Nur Besteller'], ['no', 'Ohne Auftrag']];
    $('#tChips').innerHTML = chips.map(([v, t]) => `<button type="button" data-v="${v}" aria-pressed="${st.filter === v}">${t}</button>`).join('');
    $('#tChips').onclick = e => { const b = e.target.closest('button'); if (b) { st.filter = b.dataset.v; render(); } };
    const rows = p.kids.map((c, i) => ({c, h: p.hh[c.hh], o: run.dec[i]})).filter(r => st.filter === 'alle' || (st.filter === 'buy') === (r.o.pkg >= 0));
    $('#tT').innerHTML = '<tr><th>Kind</th><th>Haushalt</th><th>Einkommen</th><th>Paket</th><th>Dazu</th><th class="right">Summe</th></tr>' + rows.map(r => {
      const o = r.o, sum = o.pkg >= 0 ? st.P['p' + o.pkg] + (o.dig ? st.P['d' + o.pkg] : 0) + o.xq * st.P.x : 0;
      return `<tr${o.pkg < 0 ? ' class="muted"' : ''}><td>Kind ${r.c.id}</td><td>Haushalt ${r.h.id} · ${esc(r.h.fam)}${r.h.grand ? ', Großeltern nah' : ''}${r.c.firstYear ? ', 1. Jahr' : ''}</td><td>${r.h.inc}</td>
        <td>${o.pkg >= 0 ? esc(PK[o.pkg].name) : 'nichts bestellt'}</td><td>${[o.dig ? 'Datei-Upgrade' : '', o.xq ? o.xq + ' Einzelkauf' + (o.xq > 1 ? 'käufe' : '') : ''].filter(Boolean).join(', ')}</td><td class="right">${o.pkg >= 0 ? eur(sum) : '–'}</td></tr>`; }).join('');
    schedSweet();
  }

  const NSs = 'http://www.w3.org/2000/svg', sv = (n, a) => { const e = document.createElementNS(NSs, n); for (const k in a) e.setAttribute(k, a[k]); return e; };
  function drawCurve() {
    const key = st.curve, B = bounds(st.R)[key], pts = [];
    $('#cKeys').innerHTML = KEYS.map(k => `<button type="button" data-k="${k}" aria-pressed="${k === key}">${esc(LABEL[k])}</button>`).join('');
    $('#cKeys').onclick = e => { const b = e.target.closest('button'); if (b) { st.curve = b.dataset.k; drawCurve(); } };
    const legend = [...PK.map((q, j) => [q.name, COLORS[j % COLORS.length]]), ['Datei-Upgrades', '#9a8f2c'], ['Einzelkäufe', '#e87ba4']];
    $('#cLeg').innerHTML = legend.map(c => `<span><i style="background:${c[1]}"></i>${esc(c[0])}</span>`).join('');
    const step = B[1] - B[0] > 120 ? 2 : 1;
    for (let v = B[0]; v <= B[1]; v += step) { const P = {...st.P, [key]: v}; if (!valid(P, 1)) continue; const k = exp(P), r = revenue(k, P); pts.push({x: v, r, tot: r.total, obj: margin(k, P, st.C), k}); }
    const host = $('#cBox'); host.innerHTML = '';
    if (pts.length < 2) { host.textContent = 'Für diesen Preis gibt es bei den jetzigen Paketpreisen keinen Spielraum.'; $('#cNote').textContent = ''; return; }
    const W = Math.max(280, host.clientWidth || 520), H = 240, m = {l: 50, r: 10, t: 14, b: 26}, iw = W - m.l - m.r, ih = H - m.t - m.b;
    const x0 = pts[0].x, x1 = pts[pts.length - 1].x, ymax = Math.max(...pts.map(p => p.tot)) * 1.08 || 1;
    const X = v => m.l + (v - x0) / (x1 - x0) * iw, Y = v => m.t + ih - v / ymax * ih;
    const s = sv('svg', {viewBox: `0 0 ${W} ${H}`, width: '100%', height: H, role: 'img'});
    for (let i = 0; i <= 4; i++) { const v = ymax * i / 4; s.append(sv('line', {x1: m.l, x2: W - m.r, y1: Y(v), y2: Y(v), stroke: 'var(--line)'})); const t = sv('text', {x: m.l - 6, y: Y(v) + 4, 'text-anchor': 'end', 'font-size': 11, fill: 'var(--muted)'}); t.textContent = num(v); s.append(t); }
    const best = pts.reduce((a, p) => p.obj > a.obj ? p : a, pts[0]), near = pts.filter(p => p.obj >= best.obj * 0.98);
    s.append(sv('rect', {x: X(near[0].x), y: m.t, width: Math.max(2, X(near[near.length - 1].x) - X(near[0].x)), height: ih, fill: 'rgba(47,111,94,.08)'}));
    let base = pts.map(() => 0);
    const layers = [...PK.map((q, j) => [p => p.r.pk[j], COLORS[j % COLORS.length]]), [p => p.r.dig, '#9a8f2c'], [p => p.r.x, '#e87ba4']];
    layers.forEach(([fn, col]) => { const topv = pts.map((p, i) => base[i] + fn(p));
      s.append(sv('path', {d: 'M' + pts.map((p, i) => X(p.x) + ',' + Y(topv[i])).join(' L') + ' L' + pts.map((p, i) => X(p.x) + ',' + Y(base[i])).reverse().join(' L') + ' Z', fill: col, stroke: '#fff', 'stroke-width': 1})); base = topv; });
    [x0, Math.round((x0 + x1) / 2), x1].forEach(v => { const t = sv('text', {x: X(v), y: H - 6, 'text-anchor': 'middle', 'font-size': 11, fill: 'var(--muted)'}); t.textContent = v + ' €'; s.append(t); });
    const cur = st.P[key]; if (cur >= x0 && cur <= x1) s.append(sv('line', {x1: X(cur), x2: X(cur), y1: m.t, y2: Y(0), stroke: 'var(--ink)', 'stroke-width': 1.5}));
    s.append(sv('circle', {cx: X(best.x), cy: Y(best.tot), r: 5, fill: 'var(--ink)', stroke: '#fff', 'stroke-width': 2}));
    const hit = sv('rect', {x: m.l, y: m.t, width: iw, height: ih, fill: 'transparent', style: 'cursor:pointer'}); s.append(hit);
    hit.addEventListener('click', e => { const r = s.getBoundingClientRect(), v = x0 + ((e.clientX - r.left) / r.width * W - m.l) / iw * (x1 - x0), p = pts.reduce((a, q) => Math.abs(q.x - v) < Math.abs(a.x - v) ? q : a, pts[0]); st.P[key] = p.x; syncPrices(); render(); });
    host.append(s);
    $('#cNote').textContent = 'Höchster ' + objName() + ' bei ' + eur(best.x) + (best.x === x0 || best.x === x1 ? ' (Rand)' : '') + ': ' + eur(r10(best.obj)) + '. Hinterlegt: höchstens 2 % darunter, ' + eur(near[0].x) + ' bis ' + eur(near[near.length - 1].x) + '.';
  }
  function steps(lo, hi, n) { const o = []; for (let i = 0; i < n; i++) { const v = Math.round(lo + (hi - lo) * i / (n - 1)); if (!o.includes(v)) o.push(v); } return o; }
  function drawHeat() {
    const kx = 'p' + st.hx, ky = 'p' + st.hy, B = bounds(st.R), n = window.innerWidth < 560 ? 7 : 10, Xv = steps(B[kx][0], B[kx][1], n), Yv = steps(B[ky][0], B[ky][1], n).reverse(), host = $('#heat');
    if (kx === ky) { host.innerHTML = '<p class="small muted">Bitte zwei verschiedene Pakete wählen.</p>'; $('#hSub').textContent = ''; return; }
    const cells = []; let lo = Infinity, hi = -Infinity, bestC = null;
    Yv.forEach(yv => Xv.forEach(xv => { const P = {...st.P, [kx]: xv, [ky]: yv}; if (!valid(P, 1)) { cells.push(null); return; } const k = exp(P), v = margin(k, P, st.C); const c = {xv, yv, v}; cells.push(c); lo = Math.min(lo, v); hi = Math.max(hi, v); if (!bestC || v > bestC.v) bestC = c; }));
    host.style.gridTemplateColumns = `auto repeat(${Xv.length}, minmax(0,1fr))`;
    let html = '';
    cells.forEach((c, i) => { if (i % Xv.length === 0) html += `<span class="hl r">${Yv[i / Xv.length]} €</span>`;
      if (!c) { html += '<span></span>'; return; } const t = hi > lo ? (c.v - lo) / (hi - lo) : 1, col = `rgba(42,120,214,${0.12 + 0.85 * t})`;
      const cur = Math.abs(c.xv - st.P[kx]) <= (Xv[1] - Xv[0]) / 2 && Math.abs(c.yv - st.P[ky]) <= (Yv[0] - Yv[1]) / 2;
      html += `<button type="button" class="hc${cur ? ' cur' : ''}" style="background:${col}" data-x="${c.xv}" data-y="${c.yv}" title="${esc(PK[st.hx].name)} ${c.xv} €, ${esc(PK[st.hy].name)} ${c.yv} €: ${eur(Math.round(c.v))}">${c === bestC ? '<i></i>' : ''}</button>`; });
    html += '<span></span>' + Xv.map(v => `<span class="hl c">${v}</span>`).join('');
    host.innerHTML = html;
    host.onclick = e => { const b = e.target.closest('button'); if (!b) return; st.P[kx] = +b.dataset.x; st.P[ky] = +b.dataset.y; syncPrices(); render(); };
    $('#hSub').textContent = objName() + ' je Kombination, ' + eur(r10(lo)) + ' bis ' + eur(r10(hi)) + '. Rahmen = jetzt, Punkt = höchster Wert. Feld antippen übernimmt beide Preise.';
  }

  let swT = null, swS = null, lastSweet = null;
  function schedSweet() { clearTimeout(swT); clearTimeout(swS); $('#swSub').textContent = 'Wird berechnet …'; swT = setTimeout(drawSweet, 150); }
  function drawSweet() {
    const p = getPop(), T = T0(), minB = sx => (1 - st.drop / 100) * expected(p, st.scen, sx, st.R, st.R, T).buyers;
    const o = optimize(p, st.scen, st.sens, st.P, st.R, T, st.C, st.gap, minB(st.sens)), k0 = exp(st.P), v0 = margin(k0, st.P, st.C); lastSweet = o;
    $('#swSub').textContent = 'Preise mit dem höchsten ' + objName() + ' („' + SCEN[st.scen].label + '“, Empfindlichkeit ' + SENS[st.sens].label.toLowerCase() + '). Die Beteiligung darf höchstens um ' + num(st.drop) + ' % sinken. Gesucht wird zwischen dem halben und doppelten Ausgangspreis.';
    $('#swT').innerHTML = '<tr><th>Preis</th><th class="right">Jetzt</th><th class="right">Sweetspot</th></tr>' +
      KEYS.map(kx => `<tr><td>${esc(LABEL[kx])}</td><td class="right">${eur(st.P[kx])}</td><td class="right"><b>${eur(o.P[kx])}${o.atBound[kx] ? ' (Rand)' : ''}</b></td></tr>`).join('') +
      `<tr><td><b>${objName()}</b></td><td class="right">${eur(r10(v0))}</td><td class="right"><b>${eur(r10(o.value))}</b> (${o.value >= v0 ? '+' : ''}${num((o.value / Math.max(1, v0) - 1) * 100)} %)</td></tr>` +
      `<tr><td>Kinder mit Bestellung</td><td class="right">${num(k0.buyers)}</td><td class="right">${num(o.k.buyers)}</td></tr>` +
      (o.partBinding ? `<tr><td colspan="3" class="muted">Die Grenze bei der Beteiligung begrenzt das Ergebnis: mit höheren Preisen gäbe es mehr Umsatz, aber weniger Besteller.</td></tr>` : '');
    const ts = $('#swS'); ts.innerHTML = '<tr><th>Empfindlichkeit</th>' + PK.map(q => `<th class="right">${esc(q.name)}</th>`).join('') + `<th class="right">${objName()}</th></tr>`;
    const todo = SENS_KEYS.slice();
    const next = () => { const sx = todo.shift(); if (!sx) return; const os = sx === st.sens ? o : optimize(p, st.scen, sx, st.P, st.R, T, st.C, st.gap, minB(sx));
      ts.insertAdjacentHTML('beforeend', `<tr><td${sx === st.sens ? ' style="font-weight:650"' : ''}>${SENS[sx].label}</td>${PK.map(q => `<td class="right">${eur(os.P['p' + q.i])}${os.atBound['p' + q.i] ? ' (Rand)' : ''}</td>`).join('')}<td class="right">${eur(r10(os.value))}</td></tr>`);
      swS = setTimeout(next, 30); };
    next();
  }
  $('#swApply').onclick = () => { if (!lastSweet) return; st.P = {...lastSweet.P}; syncPrices(); render(); };

  let rt = null;
  window.calcSimRefresh = () => { clearTimeout(rt); rt = setTimeout(() => { CAL.clear(); render(); }, 250); };
  render();
})();
