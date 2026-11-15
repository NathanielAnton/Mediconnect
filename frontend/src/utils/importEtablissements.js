import { telechargerBlob } from "./csvExport";

export const NOM_MODELE_IMPORT = "modele-import-etablissements.csv";

export const extensionAcceptee = (fichier) => /\.(csv|xlsx)$/i.test(fichier.name);

// Le séparateur est détecté sur la première ligne : Excel français utilise « ; ».
const detecterSeparateur = (premiereLigne) => {
  const pointsVirgules = (premiereLigne.match(/;/g) ?? []).length;
  const virgules = (premiereLigne.match(/,/g) ?? []).length;
  return pointsVirgules >= virgules ? ";" : ",";
};

// Guillemets, retours à la ligne dans les cellules et "" échappés pris en charge.
const analyserCsv = (texte) => {
  const separateur = detecterSeparateur(texte.split(/\r?\n/, 1)[0] ?? "");
  const tableau = [];
  let ligne = [];
  let cellule = "";
  let entreGuillemets = false;

  for (let i = 0; i < texte.length; i++) {
    const caractere = texte[i];

    if (entreGuillemets) {
      if (caractere !== '"') {
        cellule += caractere;
      } else if (texte[i + 1] === '"') {
        cellule += '"';
        i++;
      } else {
        entreGuillemets = false;
      }
    } else if (caractere === '"') {
      entreGuillemets = true;
    } else if (caractere === separateur) {
      ligne.push(cellule);
      cellule = "";
    } else if (caractere === "\n" || caractere === "\r") {
      if (caractere === "\r" && texte[i + 1] === "\n") i++;
      ligne.push(cellule);
      tableau.push(ligne);
      ligne = [];
      cellule = "";
    } else {
      cellule += caractere;
    }
  }

  if (cellule !== "" || ligne.length > 0) {
    ligne.push(cellule);
    tableau.push(ligne);
  }

  return tableau;
};

const lireXlsx = async (fichier) => {
  const { default: ExcelJS } = await import("exceljs");
  const classeur = new ExcelJS.Workbook();
  await classeur.xlsx.load(await fichier.arrayBuffer());

  const feuille = classeur.worksheets[0];
  if (!feuille) return [];

  // Valeurs lues comme texte : un « +33… » saisi dans une cellule reste intact
  const tableau = [];
  for (let numero = 1; numero <= feuille.rowCount; numero++) {
    const ligne = feuille.getRow(numero);
    const cellules = [];
    for (let colonne = 1; colonne <= feuille.columnCount; colonne++) {
      cellules.push(ligne.getCell(colonne).text ?? "");
    }
    tableau.push(cellules);
  }
  return tableau;
};

const lireCsv = async (fichier) => analyserCsv((await fichier.text()).replace(/^\uFEFF/, ""));

/**
 * Lit le fichier dans le navigateur. La ligne 1 est l'en-tête, numero = ligne réelle du fichier.
 * @returns {Promise<{en_tete: string[], lignes: {numero: number, cellules: string[]}[]}>}
 */
export const lireFichierImport = async (fichier) => {
  const tableau = /\.xlsx$/i.test(fichier.name) ? await lireXlsx(fichier) : await lireCsv(fichier);
  const [enTete = [], ...corps] = tableau;

  return {
    en_tete: enTete.map((cellule) => String(cellule ?? "")),
    lignes: corps.map((cellules, index) => ({
      numero: index + 2,
      cellules: cellules.map((cellule) => String(cellule ?? "")),
    })),
  };
};

// Modèle : en-têtes = libellés des colonnes, une ligne d'exemple. Séparateur « ; », UTF-8 avec BOM.
export const telechargerModeleImport = (colonnes) => {
  const ligneCsv = (valeurs) => valeurs.map((valeur) => `"${String(valeur).replace(/"/g, '""')}"`).join(";");
  const contenu = [
    ligneCsv(colonnes.map((colonne) => colonne.libelle)),
    ligneCsv(colonnes.map((colonne) => colonne.exemple)),
  ].join("\r\n");

  telechargerBlob(new Blob(["\uFEFF" + contenu], { type: "text/csv;charset=utf-8" }), NOM_MODELE_IMPORT);
};
