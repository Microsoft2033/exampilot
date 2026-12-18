(() => {
    const DATABASE_NAME = 'exampilot-offline-v1';
    const STORE_NAME = 'packs';

    const openDatabase = () => new Promise((resolve, reject) => {
        if (!('indexedDB' in window)) {
            reject(new Error('Offline storage is not available in this browser.'));
            return;
        }

        const request = indexedDB.open(DATABASE_NAME, 1);
        request.onupgradeneeded = () => {
            if (!request.result.objectStoreNames.contains(STORE_NAME)) {
                request.result.createObjectStore(STORE_NAME, { keyPath: 'sessionId' });
            }
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error || new Error('Offline storage could not be opened.'));
        request.onblocked = () => reject(new Error('Close other ExamPilot tabs before using offline storage.'));
    });

    const withStore = async (mode, action) => {
        const database = await openDatabase();
        return new Promise((resolve, reject) => {
            const transaction = database.transaction(STORE_NAME, mode);
            const store = transaction.objectStore(STORE_NAME);
            let result;
            try {
                result = action(store);
            } catch (error) {
                database.close();
                reject(error);
                return;
            }
            transaction.oncomplete = () => {
                database.close();
                resolve(result?.result);
            };
            transaction.onerror = () => {
                database.close();
                reject(transaction.error || new Error('Offline storage could not be updated.'));
            };
            transaction.onabort = () => {
                database.close();
                reject(transaction.error || new Error('Offline storage update was cancelled.'));
            };
        });
    };

    const requestResult = (request) => new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error || new Error('Offline data could not be read.'));
    });

    const removeAll = () => new Promise((resolve, reject) => {
        const request = indexedDB.deleteDatabase(DATABASE_NAME);
        const timeout = window.setTimeout(() => reject(new Error('Offline data is open in another tab and could not be cleared.')), 3000);
        request.onsuccess = () => {
            window.clearTimeout(timeout);
            resolve();
        };
        request.onerror = () => {
            window.clearTimeout(timeout);
            reject(request.error || new Error('Offline data could not be cleared.'));
        };
        request.onblocked = () => {
            window.clearTimeout(timeout);
            reject(new Error('Offline data is open in another tab and could not be cleared.'));
        };
    });

    window.ExamPilotOfflineStore = {
        async save(pack) {
            return withStore('readwrite', (store) => store.put(pack));
        },
        async get(sessionId) {
            const database = await openDatabase();
            try {
                const transaction = database.transaction(STORE_NAME, 'readonly');
                return await requestResult(transaction.objectStore(STORE_NAME).get(Number(sessionId)));
            } finally {
                database.close();
            }
        },
        async list() {
            const database = await openDatabase();
            try {
                const transaction = database.transaction(STORE_NAME, 'readonly');
                return await requestResult(transaction.objectStore(STORE_NAME).getAll());
            } finally {
                database.close();
            }
        },
        async remove(sessionId) {
            return withStore('readwrite', (store) => store.delete(Number(sessionId)));
        },
        clear: removeAll,
        async removeOtherOwners(ownerId) {
            const packs = await this.list();
            const stale = packs.filter((pack) => Number(pack.ownerId) !== Number(ownerId));
            if (stale.length === 0) return;
            const database = await openDatabase();
            try {
                const transaction = database.transaction(STORE_NAME, 'readwrite');
                const store = transaction.objectStore(STORE_NAME);
                stale.forEach((pack) => store.delete(Number(pack.sessionId)));
                await new Promise((resolve, reject) => {
                    transaction.oncomplete = resolve;
                    transaction.onerror = () => reject(transaction.error || new Error('Previous account data could not be cleared.'));
                    transaction.onabort = () => reject(transaction.error || new Error('Previous account data could not be cleared.'));
                });
            } finally {
                database.close();
            }
        },
    };
})();
