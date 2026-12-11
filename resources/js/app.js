//
// Lazily load the contract share sheet only on pages that mount it.
if (document.getElementById('contract-share-root')) {
    import('./contract-share.js');
}
