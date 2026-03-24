if (typeof jQuery !== "undefined") {
  $(document).ready(function () {
    $(".searchable-select").select2({
      width: "100%",
      // placeholder: "Sélectionner une option",
      allowClear: true,
    });
  });
}
// Fonctions JavaScript utilitaires

/**
 * Ouvre le modal d'ajout de produit
 */
function openProductModal() {
  const modal = document.getElementById("productModal");
  if (modal) {
    modal.classList.toggle("hidden");
  }
}

/**
 * Édite un produit
 */
function editProduct(productId) {
  // À implémenter - récupérer les données du produit et ouvrir le modal
  console.log("Edit product:", productId);
}

/**
 * Supprime un produit avec confirmation
 */
function deleteProduct(productId, type) {
  if (confirm("Êtes-vous sûr de vouloir supprimer cet élément?")) {
    const form = document.createElement("form");
    form.method = "POST";
    form.innerHTML = `
            <input type="hidden" name="action" value="delete_${type}">
            <input type="hidden" name="${type}_id" value="${productId}">
            <input type="hidden" name="csrf_token" value="${getCsrfTokenFromPage()}">
        `;
    document.body.appendChild(form);
    form.submit();
  }
}

/**
 * Récupère le token CSRF de la page
 */
function getCsrfTokenFromPage() {
  const token = document.querySelector('input[name="csrf_token"]');
  return token ? token.value : "";
}

/**
 * Formate un nombre en devise
 */
function formatCurrency(value) {
  return new Intl.NumberFormat("fr-FR", {
    style: "currency",
    currency: "XOF",
    minimumFractionDigits: 0,
  }).format(value);
}

/**
 * Affiche une notification
 */
function showNotification(message, type = "info") {
  const notification = document.createElement("div");
  notification.className = `notification notification-${type}`;
  notification.textContent = message;

  // Ajouter des styles en ligne
  notification.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 16px;
        border-radius: 6px;
        z-index: 9999;
        background-color: ${getNotificationColor(type)};
        color: white;
        font-weight: 600;
        animation: slideIn 0.3s ease-in-out;
    `;

  document.body.appendChild(notification);

  setTimeout(() => {
    notification.style.animation = "slideOut 0.3s ease-in-out";
    setTimeout(() => notification.remove(), 300);
  }, 3000);
}

/**
 * Obtient la couleur de la notification
 */
function getNotificationColor(type) {
  const colors = {
    success: "#10b981",
    danger: "#ef4444",
    warning: "#f59e0b",
    info: "#3b82f6",
  };
  return colors[type] || colors["info"];
}

/**
 * Valide un formulaire
 */
function validateForm(formId) {
  const form = document.getElementById(formId);
  if (!form) return false;

  const inputs = form.querySelectorAll(
    "input[required], textarea[required], select[required]",
  );
  let isValid = true;

  inputs.forEach((input) => {
    if (!input.value.trim()) {
      input.classList.add("error");
      isValid = false;
    } else {
      input.classList.remove("error");
    }
  });

  return isValid;
}

/**
 * Charge les données en AJAX
 */
async function fetchData(url) {
  try {
    const response = await fetch(url);
    if (!response.ok) {
      throw new Error("Erreur réseau");
    }
    return await response.json();
  } catch (error) {
    console.error("Erreur:", error);
    return null;
  }
}

/**
 * Envoie des données en AJAX
 */
async function submitForm(url, formData) {
  try {
    const response = await fetch(url, {
      method: "POST",
      body: new FormData(formData),
    });
    if (!response.ok) {
      throw new Error("Erreur lors de l'envoi");
    }
    return await response.json();
  } catch (error) {
    console.error("Erreur:", error);
    return null;
  }
}

/**
 * Exporte un tableau en CSV
 */
function exportToCSV(tableId, filename) {
  const table = document.getElementById(tableId);
  if (!table) return;

  let csv = [];
  const rows = table.querySelectorAll("tr");

  rows.forEach((row) => {
    const cols = row.querySelectorAll("td, th");
    const csvCols = Array.from(cols).map((col) => {
      let text = col.textContent.trim();
      // Échappe les guillemets
      text = text.replace(/"/g, '""');
      return `"${text}"`;
    });
    csv.push(csvCols.join(","));
  });

  downloadCSV(csv.join("\n"), filename);
}

/**
 * Télécharge un fichier CSV
 */
function downloadCSV(csv, filename) {
  const csvFile = new Blob([csv], { type: "text/csv;charset=utf-8;" });
  const link = document.createElement("a");
  const url = URL.createObjectURL(csvFile);

  link.setAttribute("href", url);
  link.setAttribute("download", filename);
  link.style.visibility = "hidden";

  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
}

// Ajouter les animations CSS
const style = document.createElement("style");
style.textContent = `
    @keyframes slideIn {
        from {
            transform: translateX(400px);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }
    
    @keyframes slideOut {
        from {
            transform: translateX(0);
            opacity: 1;
        }
        to {
            transform: translateX(400px);
            opacity: 0;
        }
    }
    
    input.error {
        border-color: #ef4444 !important;
        background-color: #fee2e2 !important;
    }
`;
document.head.appendChild(style);
