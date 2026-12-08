const STORAGE_KEY = 'pm_coordinator_campus';
const VALID_CODES = new Set(['CENTRAL', 'VALLE']);
let memoryCode = 'CENTRAL';

export function campusCode() {
    try {
        const code = localStorage.getItem(STORAGE_KEY);
        if (code === null) return memoryCode;
        memoryCode = VALID_CODES.has(code) ? code : 'CENTRAL';
        return memoryCode;
    } catch {
        return memoryCode;
    }
}

export function saveCampusCode(code) {
    if (!VALID_CODES.has(code)) throw new TypeError('La sede seleccionada no es v\u00e1lida.');
    memoryCode = code;
    try {
        localStorage.setItem(STORAGE_KEY, code);
    } catch {
        // El contexto sigue funcionando durante esta navegaci\u00f3n.
    }
}

export function clearCampusCode() {
    memoryCode = 'CENTRAL';
    try {
        localStorage.removeItem(STORAGE_KEY);
    } catch {
        // El almacenamiento puede estar deshabilitado.
    }
}

export function campusLabel(code = campusCode()) {
    return code === 'VALLE' ? 'Sede Valle' : 'Sede Central';
}


export function isCampusScopedPath(path) {
    const sharedCurriculum = path === '/courses' || path.startsWith('/courses/') ||
        path.startsWith('/coordinator/courses') || path.startsWith('/coordinator/curriculum');
    return !sharedCurriculum && (path === '/academic-periods' || path.startsWith('/academic-periods/') || path.startsWith('/coordinator/'));
}

export function contextualQuery(path, query = {}, code = campusCode()) {
    return isCampusScopedPath(path) ? { ...query, campus: code } : query;
}
