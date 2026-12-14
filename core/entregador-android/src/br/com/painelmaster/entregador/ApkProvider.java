package br.com.painelmaster.entregador;

import android.content.ContentProvider;
import android.content.ContentValues;
import android.database.Cursor;
import android.net.Uri;
import android.os.ParcelFileDescriptor;
import java.io.File;
import java.io.FileNotFoundException;

/** Serve só o APK de atualização baixado no cache, p/ o instalador
 *  do Android abrir com permissão temporária (sem expor arquivos). */
public class ApkProvider extends ContentProvider {
    @Override public boolean onCreate() { return true; }
    @Override public ParcelFileDescriptor openFile(Uri uri, String mode)
            throws FileNotFoundException {
        if (!"update.apk".equals(uri.getLastPathSegment()))
            throw new FileNotFoundException("arquivo não encontrado");
        File f = new File(getContext().getCacheDir(), "update.apk");
        if (!f.isFile()) throw new FileNotFoundException("atualização não baixada");
        return ParcelFileDescriptor.open(f, ParcelFileDescriptor.MODE_READ_ONLY);
    }
    @Override public String getType(Uri uri) {
        return "application/vnd.android.package-archive";
    }
    @Override public Cursor query(Uri u, String[] p, String s, String[] a, String o) { return null; }
    @Override public Uri insert(Uri u, ContentValues v) { return null; }
    @Override public int delete(Uri u, String s, String[] a) { return 0; }
    @Override public int update(Uri u, ContentValues v, String s, String[] a) { return 0; }
}
