/**
 * Utility functions tests for Google Drive functionality
 */

describe('Google Drive Utility Functions', () => {
    describe('File Size Formatting', () => {
        test('formats bytes correctly', () => {
            const formatFileSize = (size) => {
                if (!size || !Number.isFinite(size)) return '';
                
                const units = ['B', 'KB', 'MB', 'GB', 'TB'];
                let unitIndex = 0;
                
                while (size >= 1024 && unitIndex < units.length - 1) {
                    size /= 1024;
                    unitIndex++;
                }
                
                return `${Math.round(size * 100) / 100} ${units[unitIndex]}`;
            };

            expect(formatFileSize(0)).toBe('');
            expect(formatFileSize(512)).toBe('512 B');
            expect(formatFileSize(1024)).toBe('1 KB');
            expect(formatFileSize(1536)).toBe('1.5 KB');
            expect(formatFileSize(1048576)).toBe('1 MB');
            expect(formatFileSize(1073741824)).toBe('1 GB');
        });
    });

    describe('Date Formatting', () => {
        test('formats ISO dates correctly', () => {
            const formatDate = (isoString) => {
                if (!isoString) return '';
                
                try {
                    const date = new Date(isoString);
                    return date.toLocaleDateString();
                } catch (error) {
                    return isoString;
                }
            };

            expect(formatDate('')).toBe('');
            expect(formatDate('2023-01-01T00:00:00Z')).toBe('1/1/2023');
            expect(formatDate('invalid-date')).toBe('Invalid Date');
        });
    });

    describe('File Type Detection', () => {
        test('detects folder mime type', () => {
            const isFolder = (mimeType) => {
                return mimeType === 'application/vnd.google-apps.folder';
            };

            expect(isFolder('application/vnd.google-apps.folder')).toBe(true);
            expect(isFolder('text/plain')).toBe(false);
            expect(isFolder('image/jpeg')).toBe(false);
        });

        test('detects Google Workspace documents', () => {
            const isGoogleDoc = (mimeType) => {
                const googleDocTypes = [
                    'application/vnd.google-apps.document',
                    'application/vnd.google-apps.spreadsheet',
                    'application/vnd.google-apps.presentation',
                ];
                return googleDocTypes.includes(mimeType);
            };

            expect(isGoogleDoc('application/vnd.google-apps.document')).toBe(true);
            expect(isGoogleDoc('application/vnd.google-apps.spreadsheet')).toBe(true);
            expect(isGoogleDoc('application/vnd.google-apps.presentation')).toBe(true);
            expect(isGoogleDoc('text/plain')).toBe(false);
        });
    });

    describe('Input Validation', () => {
        test('validates credentials input', () => {
            const validateCredentials = (clientId, clientSecret) => {
                const errors = [];
                
                if (!clientId || !clientId.trim()) {
                    errors.push('Client ID is required');
                }
                
                if (!clientSecret || !clientSecret.trim()) {
                    errors.push('Client Secret is required');
                }
                
                if (clientId && clientId.length < 10) {
                    errors.push('Client ID appears to be too short');
                }
                
                if (clientSecret && clientSecret.length < 10) {
                    errors.push('Client Secret appears to be too short');
                }
                
                return errors;
            };

            expect(validateCredentials('', '')).toEqual([
                'Client ID is required',
                'Client Secret is required'
            ]);
            
            expect(validateCredentials('short', 'short')).toEqual([
                'Client ID appears to be too short',
                'Client Secret appears to be too short'
            ]);
            
            expect(validateCredentials('valid-client-id', 'valid-client-secret')).toEqual([]);
        });

        test('validates folder names', () => {
            const validateFolderName = (name) => {
                if (!name || !name.trim()) {
                    return 'Folder name is required';
                }
                
                if (name.length > 255) {
                    return 'Folder name too long';
                }
                
                if (/[\/\\:*?"<>|]/.test(name)) {
                    return 'Folder name contains invalid characters';
                }
                
                return null;
            };

            expect(validateFolderName('')).toBe('Folder name is required');
            expect(validateFolderName('   ')).toBe('Folder name is required');
            expect(validateFolderName('a'.repeat(256))).toBe('Folder name too long');
            expect(validateFolderName('invalid/name')).toBe('Folder name contains invalid characters');
            expect(validateFolderName('valid-folder-name')).toBe(null);
        });
    });

    describe('Error Handling', () => {
        test('categorizes API errors correctly', () => {
            const categorizeError = (error) => {
                if (error.code === 'unauthorized' || error.code === 'no_access_token') {
                    return 'auth_expired';
                }
                
                if (error.code === 'forbidden') {
                    return 'permission_denied';
                }
                
                if (error.code === 'not_found' || error.code === 'file_not_found') {
                    return 'not_found';
                }
                
                if (error.code === 'file_too_large') {
                    return 'file_too_large';
                }
                
                return 'generic_error';
            };

            expect(categorizeError({ code: 'unauthorized' })).toBe('auth_expired');
            expect(categorizeError({ code: 'no_access_token' })).toBe('auth_expired');
            expect(categorizeError({ code: 'forbidden' })).toBe('permission_denied');
            expect(categorizeError({ code: 'not_found' })).toBe('not_found');
            expect(categorizeError({ code: 'file_too_large' })).toBe('file_too_large');
            expect(categorizeError({ code: 'unknown_error' })).toBe('generic_error');
        });
    });

    describe('Base64 Handling', () => {
        test('handles base64 encoding/decoding', () => {
            const testString = 'Hello, World!';
            const base64String = btoa(testString);
            const decodedString = atob(base64String);
            
            expect(base64String).toBe('SGVsbG8sIFdvcmxkIQ==');
            expect(decodedString).toBe(testString);
        });

        test('creates blob from base64 content', () => {
            const base64Content = 'SGVsbG8sIFdvcmxkIQ=='; // "Hello, World!" in base64
            const byteCharacters = atob(base64Content);
            const byteNumbers = new Array(byteCharacters.length);
            
            for (let i = 0; i < byteCharacters.length; i++) {
                byteNumbers[i] = byteCharacters.charCodeAt(i);
            }
            
            const byteArray = new Uint8Array(byteNumbers);
            const blob = new Blob([byteArray], { type: 'text/plain' });
            
            expect(blob.size).toBe(13); // "Hello, World!" is 13 characters
            expect(blob.type).toBe('text/plain');
        });
    });
});