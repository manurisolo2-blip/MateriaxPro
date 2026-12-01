/**
 * Validación automática en tiempo real y UI de errores propia para el registro de empresas.
 * Replica las reglas de App\Validation\EmpresaRules para dar feedback inmediato sin popups nativos.
 */
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('registerForm');
    if (!form) return;

    const summaryBox  = document.getElementById('register-error-summary');
    const summaryList = document.getElementById('register-error-list');
    const checklist   = document.getElementById('password-checklist');

    const ALLOWED_CUIT_PREFIXES = new Set(['20', '23', '24', '27', '30', '33', '34']);
    const BLOCKED_CUIT_CORES    = new Set([
        '01234567', '12345678', '23456789', '87654321', '76543210',
        '11223344', '98765432', '00000000',
    ]);
    const BLOCKED_PHONE_SEQS    = new Set([
        '012345', '123456', '234567', '345678', '456789',
        '987654', '876543', '765432', '654321', '543210',
        '112233', '121212', '000000', '111111', '222222',
        '333333', '444444', '555555', '666666', '777777', '888888', '999999',
    ]);
    const BLOCKED_PLACEHOLDERS  = new Set([
        'test', 'prueba', 'pruebas', 'ejemplo', 'fake', 'falso', 'falsa',
        'asdf', 'asdfg', 'asdfgh', 'qwer', 'qwerty', 'zxcv', 'zxcvb',
        'ninguno', 'ninguna', 'sin datos', 'nada', 'hola', 'pepito', 'fulano',
        'empresa', 'mi empresa', 'mi casa', 'calle falsa', 'direccion',
        'domicilio', 'lorem', 'ipsum', 'xxx', 'xxxx', 'abcd', 'abcde', 'jaja', 'jajaja',
    ]);
    const DISPOSABLE_DOMAINS    = new Set([
        'mailinator.com', 'yopmail.com', 'yopmail.fr', 'yopmail.net',
        'guerrillamail.com', 'guerrillamail.org', '10minutemail.com',
        'tempmail.com', 'temp-mail.org', 'throwawaymail.com', 'sharklasers.com',
        'trashmail.com', 'fakeinbox.com', 'dispostable.com', 'getnada.com',
        'maildrop.cc', 'example.com', 'example.org', 'example.net',
        'test.com', 'test.org', 'invalid.com', 'fake.com', 'asd.com',
        'aaa.com', 'correo.com',
    ]);
    const SHORT_ALLOWED_WORDS   = new Set([
        'sa', 'srl', 'sas', 'sh', 'sc', 'sca', 'saic', 'saci', 'km', 'sn',
        'lt', 'mz', 'av', 'bv', 'bvd', 'gral', 'pte', 'dr', 'ing', 'sta',
        'sto', 'pje', 'nro', 'pb', 'dto', 'dpto', 'of', 'loc', 'int', 'ext',
        'ind', 'nac', 'prov', 'sur', 'norte', 'este', 'oeste', 'del', 'las',
        'los', 'con', 'por', 'sin', 'iii', 'ii', 'iv',
    ]);
    const WEAK_PASSWORDS        = new Set([
        '12345678', '123456789', '1234567890', 'password', 'password1',
        'qwerty12', 'qwerty123', 'abcd1234', 'admin123', 'materiax1',
    ]);

    const foldText = (str) => String(str || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();

    const normalizeSpace = (str) => String(str || '').replace(/\s+/g, ' ').trim();

    const hasGibberish = (folded) => {
        const compact = folded.replace(/[^a-z0-9]/g, '');
        if (/(asdf|qwer|zxcv|hjkl|uiop|fghj)/.test(compact)) return true;
        for (const w of folded.split(/\s+/)) {
            const letters = w.replace(/[^a-z]/g, '');
            if (letters.length >= 5 && !SHORT_ALLOWED_WORDS.has(letters) && !/[aeiou]/.test(letters)) {
                return true;
            }
        }
        return false;
    };

    const getCityListForProvince = (prov) => {
        const dl = document.getElementById('lista-localidades');
        if (!dl || !prov) return [];
        const target = foldText(prov);
        const out    = [];
        dl.querySelectorAll('option').forEach((opt) => {
            if (foldText(opt.dataset.provincia || '') === target) {
                const name = (opt.value || '').trim();
                if (name) out.push({ name, fold: foldText(name) });
            }
        });
        return out;
    };

    const fieldOrder = [
        'nombre', 'cuit', 'rubro', 'email', 'telefono',
        'provincia', 'ciudad', 'direccion', 'password', 'pass_confirm',
    ];

    const fields = Object.fromEntries(
        fieldOrder.map((id) => [id, document.getElementById(id)])
    );

    const touched = new Set();

    const updatePasswordChecklist = () => {
        if (!checklist || !fields.password || !fields.pass_confirm) return;
        const pwd  = fields.password.value;
        const conf = fields.pass_confirm.value;
        const checks = {
            length: pwd.length >= 8 && pwd.length <= 100,
            mix:    /\p{L}/u.test(pwd) && /\d/.test(pwd),
            match:  pwd.length > 0 && conf === pwd,
        };
        checklist.querySelectorAll('li[data-req]').forEach((li) => {
            li.classList.toggle('is-met', Boolean(checks[li.dataset.req]));
        });
    };

    const validators = {
        nombre(val) {
            const v = normalizeSpace(val);
            if (!v) return { ok: false, msg: 'La razón social o nombre de la empresa es obligatorio.' };
            if (v.length < 3 || v.length > 100) return { ok: false, msg: 'Debe tener entre 3 y 100 caracteres.' };
            if (/https?:\/\/|www\.|@/i.test(v)) return { ok: false, msg: 'No puede contener enlaces web ni correos electrónicos.' };
            const letters = v.match(/\p{L}/gu) || [];
            if (letters.length < 2) return { ok: false, msg: 'Ingresá una razón social real con al menos 2 letras.' };
            const compact = v.toLowerCase().replace(/[^\p{L}\p{N}]/gu, '');
            if (/(.)\1{3,}/u.test(compact)) return { ok: false, msg: 'Contiene caracteres repetidos sin sentido.' };
            if (new Set(letters.map((c) => c.toLowerCase())).size < 2) return { ok: false, msg: 'Ingresá una razón social válida (no repitas una misma letra).' };
            const folded = foldText(v);
            if (BLOCKED_PLACEHOLDERS.has(folded) || hasGibberish(folded)) {
                return { ok: false, msg: 'Ingresá la razón social o nombre comercial real de tu empresa, no texto de prueba.' };
            }
            return { ok: true, msg: 'Razón social válida.' };
        },
        cuit(val) {
            const raw = String(val || '').trim();
            if (!raw) return { ok: false, msg: 'El CUIT o CUIL es obligatorio.' };
            if (!/^[0-9.\-\s]+$/.test(raw)) return { ok: false, msg: 'Solo puede contener dígitos y guiones (ej: 30-71234567-9).' };
            const d = raw.replace(/\D/g, '');
            if (d.length !== 11) return { ok: false, msg: 'Debe tener exactamente 11 dígitos.' };
            const prefix = d.slice(0, 2);
            if (!ALLOWED_CUIT_PREFIXES.has(prefix)) return { ok: false, msg: 'El prefijo debe iniciar con 20, 23, 24, 27, 30, 33 o 34.' };
            const core = d.slice(2, 10);
            if (/^(\d)\1{7}$/.test(core) || BLOCKED_CUIT_CORES.has(core) || Number(core) < 1000000) {
                return { ok: false, msg: 'El número interno del CUIT no corresponde a un identificador válido.' };
            }
            const weights = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
            let sum = 0;
            for (let i = 0; i < 10; i++) sum += Number(d[i]) * weights[i];
            let dv = 11 - (sum % 11);
            if (dv === 11) dv = 0;
            if (dv === 10 || dv !== Number(d[10])) {
                return { ok: false, msg: 'CUIT/CUIL inválido: no coincide el dígito verificador oficial.' };
            }
            const label = ['30', '33', '34'].includes(prefix) ? 'CUIT válido (Persona Jurídica).' : 'CUIL/CUIT válido (Titular).';
            return { ok: true, msg: label };
        },
        rubro(val) {
            if (!String(val || '').trim()) return { ok: false, msg: 'Seleccioná el rubro industrial principal.' };
            return { ok: true, msg: 'Rubro seleccionado.' };
        },
        email(val) {
            const v = String(val || '').trim().toLowerCase();
            if (!v) return { ok: false, msg: 'El correo electrónico es obligatorio.' };
            if (v.length > 150 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) return { ok: false, msg: 'Ingresá un correo electrónico con formato válido.' };
            const [local, domain] = v.split('@');
            if (local.length < 2 || domain.includes('..') || domain.startsWith('-') || domain.endsWith('-') || !/^[a-z0-9.-]{2,}\.[a-z]{2,12}$/.test(domain)) {
                return { ok: false, msg: 'El dominio del correo debe incluir una extensión real (ej: .com, .com.ar).' };
            }
            const hostPart = domain.split('.')[0] || '';
            if (local.length <= 4 && local === hostPart) return { ok: false, msg: 'Ingresá un correo electrónico real de contacto.' };
            for (const blocked of DISPOSABLE_DOMAINS) {
                if (domain === blocked || domain.endsWith(`.${blocked}`)) {
                    return { ok: false, msg: 'No se admiten correos temporales ni dominios ficticios.' };
                }
            }
            return { ok: true, msg: 'Correo electrónico válido.' };
        },
        telefono(val) {
            const raw = String(val || '').trim();
            if (!raw) return { ok: false, msg: 'El teléfono de contacto es obligatorio.' };
            if (!/^\+?[0-9\-\s()]+$/.test(raw)) return { ok: false, msg: 'Solo puede contener números, espacios, guiones, paréntesis o + inicial.' };
            const digits      = raw.replace(/\D/g, '');
            const isIntlNonAr = raw.startsWith('+') && !digits.startsWith('54');
            let sig           = digits;
            if (isIntlNonAr) {
                if (digits.length < 9 || digits.length > 15) return { ok: false, msg: 'Ingresá un teléfono internacional válido (entre 9 y 15 dígitos).' };
            } else {
                if (raw.startsWith('+54') || (sig.startsWith('54') && sig.length >= 12)) {
                    sig = sig.slice(2);
                    if (sig.startsWith('9') && sig.length === 11) sig = sig.slice(1);
                }
                sig = sig.replace(/^0+/, '');
                if (sig.length < 10 || sig.length > 12) {
                    return { ok: false, msg: 'Ingresá un teléfono argentino completo con código de área (ej: 3571 421500 o +54 9 351 5551234).' };
                }
                if (!/^(11|2\d|3\d)/.test(sig)) {
                    return { ok: false, msg: 'Código de área argentino inválido (debe iniciar con 11, 2xx o 3xx).' };
                }
            }
            if (new Set(sig.split('')).size < 3) return { ok: false, msg: 'El número de teléfono no parece real (dígitos repetidos).' };
            const tail6 = sig.slice(-6);
            const tail7 = sig.slice(-7);
            if (BLOCKED_PHONE_SEQS.has(tail6) || tail7.includes('123456') || tail7.includes('654321')) {
                return { ok: false, msg: 'Ingresá un número de teléfono real, no secuencias repetidas.' };
            }
            return { ok: true, msg: 'Teléfono válido.' };
        },
        provincia(val) {
            if (!String(val || '').trim()) return { ok: false, msg: 'Seleccioná la provincia de radicación.' };
            return { ok: true, msg: 'Provincia seleccionada.' };
        },
        ciudad(val) {
            const prov = fields.provincia ? fields.provincia.value.trim() : '';
            if (!prov) return { ok: false, msg: 'Primero seleccioná la provincia para habilitar las localidades.' };
            const v = String(val || '').trim();
            if (!v) return { ok: false, msg: 'Seleccioná una ciudad o localidad válida de la lista.' };
            const list  = getCityListForProvince(prov);
            const match = list.find((item) => item.fold === foldText(v));
            if (!match) {
                return { ok: false, msg: `Elegí una localidad registrada en ${prov} desde el desplegable.` };
            }
            if (fields.ciudad && fields.ciudad.value !== match.name) {
                fields.ciudad.value = match.name;
            }
            return { ok: true, msg: `Localidad verificada en ${prov}.` };
        },
        direccion(val) {
            const v = normalizeSpace(val);
            if (!v) return { ok: false, msg: 'El domicilio fiscal o de planta es obligatorio.' };
            if (v.length < 5 || v.length > 150) return { ok: false, msg: 'Debe tener entre 5 y 150 caracteres.' };
            const letters = v.match(/\p{L}/gu) || [];
            if (letters.length < 3) return { ok: false, msg: 'Ingresá un domicilio real que incluya calle, ruta o parque industrial.' };
            const compact = v.toLowerCase().replace(/[^\p{L}\p{N}]/gu, '');
            if (/(.)\1{3,}/u.test(compact)) return { ok: false, msg: 'Contiene caracteres repetidos no válidos.' };
            if (new Set(letters.map((c) => c.toLowerCase())).size < 3) return { ok: false, msg: 'Ingresá una dirección postal coherente.' };
            const folded = foldText(v);
            if (BLOCKED_PLACEHOLDERS.has(folded) || folded.includes('calle falsa') || hasGibberish(folded)) {
                return { ok: false, msg: 'Ingresá un domicilio real de calle, ruta o parque industrial.' };
            }
            const hasNumber = /\d/.test(v);
            const hasRef    = /\b(s\/n|sin\s*n[uú]mero|parque\s+industrial|zona\s+industrial|pol[ií]gono|ruta|camino|acceso|predio|lote|manzana|km)\b/iu.test(v);
            if (!hasNumber && !hasRef) {
                return { ok: false, msg: 'Indicá calle y altura (ej: Av. Savio 1420) o referencia real (Ruta, Parque Industrial, s/n).' };
            }
            return { ok: true, msg: 'Domicilio válido.' };
        },
        password(val) {
            const p = String(val || '');
            if (!p) return { ok: false, msg: 'La contraseña es obligatoria.' };
            if (p.length < 8 || p.length > 100) return { ok: false, msg: 'Debe tener al menos 8 caracteres.' };
            if (!/\p{L}/u.test(p) || !/\d/.test(p)) return { ok: false, msg: 'Debe combinar al menos una letra y un número.' };
            const lower = p.toLowerCase();
            if (WEAK_PASSWORDS.has(lower) || /^(.)\1+$/.test(p)) return { ok: false, msg: 'Elegí una contraseña menos predecible.' };
            const emailLocal = fields.email && fields.email.value.includes('@') ? fields.email.value.split('@')[0].trim().toLowerCase() : '';
            if (emailLocal.length >= 4 && lower.includes(emailLocal)) {
                return { ok: false, msg: 'La contraseña no puede incluir tu correo electrónico.' };
            }
            return { ok: true, msg: 'Contraseña segura.' };
        },
        pass_confirm(val) {
            const conf = String(val || '');
            const pwd  = fields.password ? fields.password.value : '';
            if (!conf) return { ok: false, msg: 'Debés confirmar tu contraseña.' };
            if (conf !== pwd) return { ok: false, msg: 'Las contraseñas no coinciden.' };
            return { ok: true, msg: 'Las contraseñas coinciden.' };
        },
    };

    const renderFieldState = (id, res) => {
        const el = fields[id];
        if (!el) return;
        const group = el.closest('.form-group');
        if (!group) return;

        el.classList.remove('is-invalid', 'is-valid');
        group.querySelectorAll('.field-error, .field-ok').forEach((n) => n.remove());

        if (!res) return;
        el.classList.add(res.ok ? 'is-valid' : 'is-invalid');
        el.setAttribute('aria-invalid', res.ok ? 'false' : 'true');

        const badge = document.createElement('span');
        badge.className = res.ok ? 'field-ok' : 'field-error';
        badge.textContent = res.msg;
        group.appendChild(badge);
    };

    const validateOne = (id) => {
        const el = fields[id];
        if (!el || !validators[id]) return { ok: true, msg: '' };
        const res = validators[id](el.value);
        renderFieldState(id, res);
        return res;
    };

    fieldOrder.forEach((id) => {
        const el = fields[id];
        if (!el) return;

        if (id === 'cuit') {
            el.addEventListener('blur', () => {
                const d = el.value.replace(/\D/g, '');
                if (d.length === 11) {
                    el.value = `${d.slice(0, 2)}-${d.slice(2, 10)}-${d.slice(10)}`;
                }
            });
        }

        const handleValidate = () => {
            touched.add(id);
            validateOne(id);
            if (id === 'password') {
                updatePasswordChecklist();
                if (fields.pass_confirm && (touched.has('pass_confirm') || fields.pass_confirm.value !== '')) {
                    validateOne('pass_confirm');
                }
            }
            if (id === 'provincia' && fields.ciudad && !fields.ciudad.disabled && (touched.has('ciudad') || fields.ciudad.value !== '')) {
                validateOne('ciudad');
            }
        };

        el.addEventListener('blur', handleValidate);
        el.addEventListener('change', handleValidate);
        el.addEventListener('input', () => {
            if (id === 'password' || id === 'pass_confirm') {
                updatePasswordChecklist();
            }
            if (id === 'cuit' && el.value.replace(/\D/g, '').length === 11) {
                touched.add(id);
            }
            if (touched.has(id) || id === 'pass_confirm') {
                validateOne(id);
            }
            if (id === 'password' && fields.pass_confirm && fields.pass_confirm.value !== '') {
                validateOne('pass_confirm');
            }
        });
    });

    updatePasswordChecklist();

    form.addEventListener('submit', (e) => {
        const errors = [];
        let firstInvalid = null;

        fieldOrder.forEach((id) => {
            touched.add(id);
            const res = validateOne(id);
            if (!res.ok) {
                if (!firstInvalid && fields[id] && !fields[id].disabled) {
                    firstInvalid = fields[id];
                }
                const labelEl = fields[id]?.closest('.form-group')?.querySelector('label');
                const label   = (labelEl ? labelEl.textContent.replace('*', '').trim() : id);
                errors.push(`${label}: ${res.msg}`);
            }
        });

        if (errors.length > 0) {
            e.preventDefault();
            if (summaryBox && summaryList) {
                summaryList.innerHTML = '';
                errors.forEach((text) => {
                    const li = document.createElement('li');
                    li.textContent = text;
                    summaryList.appendChild(li);
                });
                summaryBox.hidden = false;
                summaryBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            if (firstInvalid) {
                firstInvalid.focus({ preventScroll: true });
            }
        } else if (summaryBox) {
            summaryBox.hidden = true;
        }
    });
});
