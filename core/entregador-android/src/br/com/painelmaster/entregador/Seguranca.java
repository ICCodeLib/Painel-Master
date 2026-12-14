package br.com.painelmaster.entregador;

import android.app.Activity;
import android.content.Context;
import android.content.SharedPreferences;
import android.hardware.biometrics.BiometricManager;
import android.hardware.biometrics.BiometricPrompt;
import android.os.Build;
import android.os.CancellationSignal;
import android.security.keystore.KeyGenParameterSpec;
import android.security.keystore.KeyProperties;
import android.util.Base64;

import java.nio.charset.StandardCharsets;
import java.security.KeyStore;
import java.util.concurrent.Executor;

import javax.crypto.Cipher;
import javax.crypto.KeyGenerator;
import javax.crypto.SecretKey;
import javax.crypto.spec.GCMParameterSpec;

/**
 * Senha padrão do entregador + biometria (digital/rosto), só no aparelho.
 *
 * A senha padrão é a senha da conta dele, usada SÓ quando o Painel pede
 * confirmação (trocar a chave Pix, excluir a conta) — nunca para abrir o
 * app. Fica criptografada com chave do AndroidKeyStore (AES-GCM); a chave
 * nunca sai do aparelho e o texto puro não é gravado em lugar nenhum.
 * Sem KeyStore funcionando, nada é guardado (não cai p/ texto puro).
 *
 * Biometria pelo framework (android.hardware.biometrics, sem biblioteca
 * externa): quando ligada e disponível, o dedo/rosto substitui digitar a
 * senha nesses casos. Em aparelho sem biometria (ou Android < 9), o app
 * usa a senha padrão direto ou pede a senha uma vez — nunca trava.
 */
public class Seguranca {
    private static final String ALIAS = "master_entregas_senha_padrao";
    public static final String PREF_BIOMETRIA = "biometria_confirmacao";

    public interface Resultado {
        void sucesso();
        void falhou(String motivo);
    }

    private static SharedPreferences prefs(Context c) {
        return c.getSharedPreferences(Api.PREFS, Context.MODE_PRIVATE);
    }

    public static boolean temSenhaPadrao(Context c) {
        return temSegredo(c, "senha_padrao");
    }

    /** Guarda a senha padrão criptografada. false = não guardou nada. */
    public static boolean guardarSenhaPadrao(Context c, String senha) {
        return guardarSegredo(c, "senha_padrao", senha);
    }

    /** Lê a senha padrão ("" se não houver ou não der p/ abrir). */
    public static String lerSenhaPadrao(Context c) {
        return lerSegredo(c, "senha_padrao");
    }

    public static void apagarSenhaPadrao(Context c) {
        apagarSegredo(c, "senha_padrao");
    }

    // ---- segredos genéricos no aparelho (senha padrão, tokens Google) ----
    // Mesma chave do AndroidKeyStore, IV próprio por segredo. Token/senha
    // nunca ficam em texto puro nem saem do aparelho.
    public static boolean temSegredo(Context c, String nome) {
        SharedPreferences p = prefs(c);
        return !p.getString(nome + "_cifra", "").isEmpty()
            && !p.getString(nome + "_iv", "").isEmpty();
    }

    public static boolean guardarSegredo(Context c, String nome, String valor) {
        if (valor == null || valor.isEmpty()) return false;
        try {
            Cipher cipher = Cipher.getInstance("AES/GCM/NoPadding");
            cipher.init(Cipher.ENCRYPT_MODE, chave(true));
            byte[] cifra = cipher.doFinal(valor.getBytes(StandardCharsets.UTF_8));
            prefs(c).edit()
                .putString(nome + "_iv",
                    Base64.encodeToString(cipher.getIV(), Base64.NO_WRAP))
                .putString(nome + "_cifra",
                    Base64.encodeToString(cifra, Base64.NO_WRAP))
                .apply();
            return true;
        } catch (Exception e) {
            return false;
        }
    }

    public static String lerSegredo(Context c, String nome) {
        try {
            SharedPreferences p = prefs(c);
            String iv = p.getString(nome + "_iv", "");
            String cifra = p.getString(nome + "_cifra", "");
            if (iv.isEmpty() || cifra.isEmpty()) return "";
            Cipher cipher = Cipher.getInstance("AES/GCM/NoPadding");
            cipher.init(Cipher.DECRYPT_MODE, chave(false),
                new GCMParameterSpec(128, Base64.decode(iv, Base64.NO_WRAP)));
            return new String(cipher.doFinal(Base64.decode(cifra, Base64.NO_WRAP)),
                StandardCharsets.UTF_8);
        } catch (Exception e) {
            return "";
        }
    }

    public static void apagarSegredo(Context c, String nome) {
        prefs(c).edit().remove(nome + "_iv").remove(nome + "_cifra").apply();
    }

    private static SecretKey chave(boolean criarSeFaltar) throws Exception {
        KeyStore ks = KeyStore.getInstance("AndroidKeyStore");
        ks.load(null);
        if (ks.containsAlias(ALIAS)) {
            return ((KeyStore.SecretKeyEntry) ks.getEntry(ALIAS, null)).getSecretKey();
        }
        if (!criarSeFaltar) throw new Exception("sem chave");
        KeyGenerator gen = KeyGenerator.getInstance(
            KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore");
        gen.init(new KeyGenParameterSpec.Builder(ALIAS,
                KeyProperties.PURPOSE_ENCRYPT | KeyProperties.PURPOSE_DECRYPT)
            .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
            .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
            .setKeySize(256)
            .build());
        return gen.generateKey();
    }

    /** Digital/rosto cadastrado e utilizável neste aparelho? */
    public static boolean biometriaDisponivel(Context c) {
        if (Build.VERSION.SDK_INT < 28) return false;
        try {
            if (Build.VERSION.SDK_INT >= 30) {
                BiometricManager bm = c.getSystemService(BiometricManager.class);
                return bm != null && bm.canAuthenticate(
                    BiometricManager.Authenticators.BIOMETRIC_WEAK)
                    == BiometricManager.BIOMETRIC_SUCCESS;
            }
            // Android 9/10: sem canAuthenticate com autenticador; o prompt
            // responde erro na hora se não houver digital/rosto cadastrado.
            return c.getPackageManager().hasSystemFeature(
                    android.content.pm.PackageManager.FEATURE_FINGERPRINT)
                || c.getPackageManager().hasSystemFeature(
                    android.content.pm.PackageManager.FEATURE_FACE);
        } catch (Exception e) {
            return false;
        }
    }

    public static boolean biometriaLigada(Context c) {
        return prefs(c).getBoolean(PREF_BIOMETRIA, true);
    }

    public static void definirBiometria(Context c, boolean ligada) {
        prefs(c).edit().putBoolean(PREF_BIOMETRIA, ligada).apply();
    }

    /**
     * Pede digital/rosto. Sucesso = pode usar a senha padrão guardada sem
     * digitar. Erro/cancelar chama falhou() — quem chamou oferece a senha.
     */
    public static void pedirBiometria(Activity act, String titulo, String subtitulo,
                                       Resultado cb) {
        if (Build.VERSION.SDK_INT < 28) {
            cb.falhou("Este Android não tem biometria pelo sistema.");
            return;
        }
        try {
            Executor executor = act.getMainExecutor();
            BiometricPrompt prompt = new BiometricPrompt.Builder(act)
                .setTitle(titulo)
                .setSubtitle(subtitulo)
                .setNegativeButton("Usar senha", executor,
                    (dialog, which) -> cb.falhou("cancelado"))
                .build();
            prompt.authenticate(new CancellationSignal(), executor,
                new BiometricPrompt.AuthenticationCallback() {
                    @Override
                    public void onAuthenticationSucceeded(
                            BiometricPrompt.AuthenticationResult result) {
                        cb.sucesso();
                    }
                    @Override
                    public void onAuthenticationError(int code, CharSequence msg) {
                        cb.falhou(msg == null ? "biometria não confirmada"
                            : msg.toString());
                    }
                    // onAuthenticationFailed: dedo/rosto não reconhecido;
                    // o próprio sistema deixa tentar de novo.
                });
        } catch (Exception e) {
            cb.falhou("biometria indisponível neste aparelho");
        }
    }
}
