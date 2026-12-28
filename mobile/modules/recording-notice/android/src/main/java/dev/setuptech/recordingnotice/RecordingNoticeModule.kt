package dev.setuptech.recordingnotice

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.graphics.Color
import android.os.Build
import androidx.core.app.NotificationCompat
import expo.modules.kotlin.exception.Exceptions
import expo.modules.kotlin.modules.Module
import expo.modules.kotlin.modules.ModuleDefinition

/**
 * O aviso da gravação. O expo-location cria o do serviço de localização, silencioso,
 * privado e com texto fixo. Aqui troca-se esse mesmo aviso (o mesmo id) por um que se
 * lê no ecrã bloqueado, com o tempo a contar e os quilómetros.
 */
class RecordingNoticeModule : Module() {
  private var serviceNoticeId: Int? = null

  private val context: Context
    get() = appContext.reactContext ?: throw Exceptions.ReactContextLost()

  private val manager: NotificationManager
    get() = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager

  override fun definition() = ModuleDefinition {
    Name("RecordingNotice")

    // Devolve false enquanto o serviço de localização ainda não pôs o aviso dele.
    Function("show") { title: String, text: String, startedAt: Double ->
      val id = findServiceNotice() ?: serviceNoticeId ?: return@Function false
      serviceNoticeId = id
      manager.notify(id, build(title, text, startedAt.toLong()))
      true
    }

    Function("hide") {
      serviceNoticeId?.let { manager.cancel(it) }
      serviceNoticeId = null
    }
  }

  private fun findServiceNotice(): Int? =
    manager.activeNotifications.firstOrNull {
      it.packageName == context.packageName && it.notification.flags and Notification.FLAG_FOREGROUND_SERVICE != 0
    }?.id

  private fun build(title: String, text: String, startedAt: Long): Notification {
    prepareChannel()

    return NotificationCompat.Builder(context, CHANNEL)
      .setSmallIcon(R.drawable.notification_icon)
      .setColor(Color.parseColor("#1E4634"))
      .setContentTitle(title)
      .setContentText(text)
      .setWhen(startedAt)
      .setShowWhen(true)
      .setUsesChronometer(true)
      .setOngoing(true)
      .setOnlyAlertOnce(true)
      .setVisibility(NotificationCompat.VISIBILITY_PUBLIC)
      .setCategory(NotificationCompat.CATEGORY_WORKOUT)
      .setForegroundServiceBehavior(NotificationCompat.FOREGROUND_SERVICE_IMMEDIATE)
      .setRequestPromotedOngoing(true)
      .setContentIntent(openApp())
      .build()
  }

  private fun openApp(): PendingIntent? {
    val intent = context.packageManager.getLaunchIntentForPackage(context.packageName) ?: return null
    intent.flags = Intent.FLAG_ACTIVITY_SINGLE_TOP

    return PendingIntent.getActivity(context, 1, intent, PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
  }

  /** Um canal próprio: o Android não deixa subir a importância do que o expo-location criou. */
  private fun prepareChannel() {
    if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O || manager.getNotificationChannel(CHANNEL) != null) {
      return
    }

    manager.createNotificationChannel(
      NotificationChannel(CHANNEL, "Gravação em curso", NotificationManager.IMPORTANCE_DEFAULT).apply {
        description = "Mostra que o james está a gravar, também com o ecrã bloqueado."
        setSound(null, null)
        enableVibration(false)
        setShowBadge(false)
        lockscreenVisibility = Notification.VISIBILITY_PUBLIC
      },
    )
  }

  private companion object {
    const val CHANNEL = "recording"
  }
}
