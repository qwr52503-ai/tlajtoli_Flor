function app() {
  return {
    user: null, stats: {}, curso: [], vocab: [], dia: null, tab: 'explorar', loading: true,
    modo: 'login', f: { nombre: '', correo: '', contrasena: '' }, err: '', racha: false,
    q: '', res: [], lec: null, quiz: null, abierta: null,
    async init() {
      const d = await api('me');
      this.user = d.user;
      if (this.user?.rol == 'admin' && !new URLSearchParams(location.search).has('app')) {
        location.replace('admin.html');
        return;
      }
      if (this.user) await this.cargar();
      this.loading = false;
    },
    async cargar() { [this.stats, this.curso, this.vocab, this.dia] = await Promise.all([api('stats'), api('curso'), api('vocab'), api('palabra_dia')]); },
    async auth() {
      this.err = '';
      try {
        const d = await api(this.modo, {}, this.f);
        if (d.user?.rol == 'admin') { location.href = 'admin.html'; return; }
        this.user = d.user;
        await this.cargar();
      } catch (e) { this.err = e.message; }
    },
    async salir() { await api('logout'); this.user = null; this.tab = 'explorar'; },
    async buscar() { this.res = this.q.length > 1 ? await api('buscar', { q: this.q }) : []; },
    get siguiente() { for (const n of this.curso) for (const u of n.unidades) for (const l of u.lecciones) if (l.estado != 'completada') return l; return null; },
    get lista() { const g = {}; this.vocab.forEach(w => (g[w.lista || 'Sin lista'] ??= []).push(w)); return Object.entries(g); },
    async abrir(id) { this.lec = await api('leccion', { id }); this.quiz = null; this.tab = 'leccion'; window.scrollTo(0, 0); },
    async practicar() {
      try { const qs = await api('quiz', { id: this.lec.id_leccion }); this.quiz = { qs, i: 0, ok: 0, sel: null, fin: false, res: null }; }
      catch (e) { alert(e.message); }
    },
    elegir(o) { const z = this.quiz; if (z.sel !== null) return; z.sel = o; if (o === z.qs[z.i].correcta) z.ok++; },
    async sig() {
      const z = this.quiz;
      if (z.i + 1 < z.qs.length) { z.i++; z.sel = null; return; }
      z.fin = true;
      z.res = await api('completar', {}, { id: this.lec.id_leccion, aciertos: z.ok, total: z.qs.length });
      await this.cargar();
    },
    cls(o) { const z = this.quiz; if (z.sel === null) return ''; return o === z.qs[z.i].correcta ? 'ok' : (o === z.sel ? 'no' : ''); },
    pct(u) { return u.total ? Math.round(u.hechas / u.total * 100) : 0; }
  };
}
