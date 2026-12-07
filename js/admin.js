const T = {
  niveles: { t: 'Niveles', pk: 'id_nivel', f: [['nombre_nivel','Nombre'],['orden','Orden','number'],['descripcion','Descripción','textarea']] },
  unidades: { t: 'Unidades', pk: 'id_unidad', f: [['nivel_id','Nivel','sel:niveles:id_nivel:nombre_nivel'],['titulo_unidad','Título'],['numero_orden','Orden','number']] },
  lecciones: { t: 'Lecciones', pk: 'id_leccion', f: [['unidad_id','Unidad','sel:unidades:id_unidad:titulo_unidad'],['titulo','Título'],['contenido_teorico','Contenido teórico','textarea'],['orden','Orden','number']] },
  vocabulario: { t: 'Vocabulario', pk: 'id_vocabulario', f: [['termino_nahuatl','Náhuatl'],['traduccion_espanol','Español'],['categoria_gramatical','Categoría gramatical'],['imgreferencia','Imagen de referencia','img']] },
  leccion_vocabulario: { t: 'Vocab. por lección', pk: 'id_leccion_vocabulario', f: [['leccion_id','Lección','sel:lecciones:id_leccion:titulo'],['vocabulario_id','Palabra','sel:vocabulario:id_vocabulario:termino_nahuatl']] },
  insignias: { t: 'Insignias', pk: 'id_insignia', f: [['nombre_insignia','Nombre'],['descripcion','Descripción','textarea']] },
};
function admin() {
  return {
    T, user: null, tab: 'niveles', rows: [], opts: {}, form: {}, msg: '', ferr: '', modal: false,
    get ok() { return this.user && this.user.rol == 'admin'; },
    async init() {
      this.user = (await api('me')).user;
      if (!this.ok) { location.replace('index.html'); return; }
      await this.load();
    },
    async load() { for (const k of ['niveles','unidades','lecciones','vocabulario']) this.opts[k] = await api('admin_list', { t: k }); await this.ir(this.tab, true); },
    async ir(t, keepMsg = false) {
      this.rows = [];
      this.tab = t;
      this.form = {};
      this.ferr = '';
      this.modal = false;
      if (!keepMsg) this.msg = '';
      const data = await api('admin_list', { t });
      if (this.tab === t) this.rows = data;
    },
    nuevo() { this.form = {}; this.ferr = ''; this.modal = true; },
    cerrar() { this.modal = false; this.ferr = ''; },
    sel(d) { const [, tb, pk, lb] = d[2].split(':'); return { tb, pk, lb }; },
    cell(d, r) {
      const v = r[d[0]]; if (v == null) return '';
      if (d[2] && d[2].startsWith('sel')) { const s = this.sel(d); const o = (this.opts[s.tb] || []).find(x => x[s.pk] == v); return o ? o[s.lb] : v; }
      return String(v).slice(0, 50);
    },
    async guardar() {
      this.ferr = '';
      try { await api('admin_save', { t: this.tab }, { data: this.form }); this.modal = false; this.msg = '✔ Guardado correctamente'; await this.load(); } catch (e) { this.ferr = '✖ ' + e.message; }
    },
    editar(r) { this.form = { ...r }; this.ferr = ''; this.modal = true; },
    async borrar(r) {
      if (!confirm('¿Eliminar? Se borrarán también los datos relacionados.')) return;
      try { await api('admin_delete', { t: this.tab }, { id: r[T[this.tab].pk] }); this.msg = '✔ Registro eliminado'; await this.load(); } catch (e) { this.msg = '✖ ' + e.message; }
    },
    async subir(ev, k) {
      if (!ev.target.files[0]) return;
      const fd = new FormData(); fd.append('img', ev.target.files[0]);
      try { this.form[k] = (await api('admin_upload', {}, fd)).ruta; } catch (e) { this.ferr = '✖ ' + e.message; }
    },
    async salir() { await api('logout'); location.replace('index.html'); },
  };
}
