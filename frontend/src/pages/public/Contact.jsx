import { Mail, Phone, MapPin } from "lucide-react";
import PublicLayout from "./PublicLayout";
import styles from "./PublicPage.module.css";

export default function Contact() {
  return (
    <PublicLayout>
      <div className={styles.container}>
        <section className={styles.hero}>
          <div className={styles.heroContent}>
            <h1 className={styles.heroTitle}>Contactez-nous</h1>
            <p className={styles.heroSubtitle}>
              Une question ? Notre équipe est à votre écoute.
            </p>
          </div>
        </section>

        <section className={styles.section}>
          <div className={styles.contactGrid}>
            <div className={styles.contactCard}>
              <div className={styles.cardIconWrapper}>
                <Mail className={styles.cardIcon} />
              </div>
              <h3 className={styles.cardTitle}>Email</h3>
              <a href="mailto:contact@medi-connect.info" className={styles.contactLink}>
                contact@medi-connect.info
              </a>
            </div>

            <div className={styles.contactCard}>
              <div className={styles.cardIconWrapper}>
                <Phone className={styles.cardIcon} />
              </div>
              <h3 className={styles.cardTitle}>Téléphone</h3>
              <p className={styles.cardText}>
                Côte d’Ivoire :{" "}
                <a href="tel:+2250789864292" className={styles.contactLink}>
                  +225 07 89 86 42 92
                </a>
              </p>
              <p className={styles.cardText}>
                France :{" "}
                <a href="tel:+33762952302" className={styles.contactLink}>
                  +33 7 62 95 23 02
                </a>
              </p>
            </div>

            <div className={styles.contactCard}>
              <div className={styles.cardIconWrapper}>
                <MapPin className={styles.cardIcon} />
              </div>
              <h3 className={styles.cardTitle}>Adresse</h3>
              <p className={styles.cardText}>À compléter</p>
            </div>
          </div>
        </section>
      </div>
    </PublicLayout>
  );
}
