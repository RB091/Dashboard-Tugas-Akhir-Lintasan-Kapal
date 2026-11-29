"""Arsitektur MSIFE, sama persis dengan sel "Arsitektur MSIFE" di notebook (versi prediksi langsung).

Nama atribut (proyeksi, fusi, norm, bilstm, fc) tidak boleh diubah karena
menjadi kunci state_dict di berkas .pt hasil pelatihan.
"""

import numpy as np
import torch.nn as nn


class MSIFE(nn.Module):
    """Multi-head self-attention (fusi informasi) -> BiLSTM -> FC (n_langkah x 2)."""

    def __init__(self, n_fitur, panjang, n_langkah, n_head=4, hidden=64, n_layer=1, residual=True):
        super().__init__()
        d_model = int(np.ceil(n_fitur / n_head) * n_head)       # harus kelipatan n_head
        self.n_langkah, self.residual = n_langkah, residual
        self.proyeksi = nn.Linear(n_fitur, d_model)
        self.fusi = nn.MultiheadAttention(d_model, n_head, batch_first=True)
        self.norm = nn.LayerNorm(d_model) if residual else nn.Identity()
        self.bilstm = nn.LSTM(d_model, hidden, n_layer, batch_first=True, bidirectional=True)
        self.fc = nn.Linear(panjang * 2 * hidden, 2 * n_langkah)

    def forward(self, x, butuh_bobot=False):
        z = self.proyeksi(x)
        f, bobot = self.fusi(z, z, z, need_weights=butuh_bobot)
        z = self.norm(z + f) if self.residual else f
        h, _ = self.bilstm(z)
        delta = self.fc(h.flatten(1)).view(-1, self.n_langkah, 2)
        return x[:, -1:, :2] + delta.cumsum(dim=1), bobot
